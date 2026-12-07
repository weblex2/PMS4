<?php

use App\Actions\Rights\DelegationRules;
use App\Actions\Rights\SyncUserHouseRoles;
use App\Models\AccessRole;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->house = House::factory()->create();
    $this->clerk = AccessRole::factory()->create();
    $this->helper = AccessRole::factory()->create();
    $this->foreign = AccessRole::factory()->create();
    $this->manager = AccessRole::factory()->withPermissions(['users.view', 'users.roles.assign'])->create();
    assignGrant($this->manager, $this->clerk);
    assignGrant($this->manager, $this->helper);

    $this->actor = User::factory()->withRoleIn($this->house, $this->manager)->create();
    $this->target = User::factory()->withRoleIn($this->house, $this->foreign)->create();
    $this->actingAs($this->actor);
});

function assignGrant(AccessRole $role, AccessRole $target, string $kind = 'assign'): void
{
    DB::table('access_role_grants')->insert(['role_id' => $role->id, 'target_role_id' => $target->id, 'kind' => $kind]);
}

/** @param  list<int|string>  $roleIds */
function assignSync(User $actor, User $target, House $house, array $roleIds): void
{
    app(SyncUserHouseRoles::class)->handle($actor, $target, $house->id, $roleIds);
}

/** @return list<int> */
function assignedRoles(User $user, House $house): array
{
    return DB::table('user_house_roles')->where(['user_id' => $user->id, 'house_id' => $house->id])
        ->orderBy('role_id')->pluck('role_id')->all();
}

/** @param  list<int|string>  $roleIds */
function expectAssignRejected(User $actor, User $target, House $house, array $roleIds): void
{
    $rows = fn () => DB::table('user_house_roles')->orderBy('user_id')->orderBy('house_id')->orderBy('role_id')->get()->toJson();
    $before = [$rows(), Audit::query()->count()];

    expect(fn () => assignSync($actor, $target, $house, $roleIds))->toThrow(AuthorizationException::class);
    expect([$rows(), Audit::query()->count()])->toBe($before);
}

it('adds and removes target roles and keeps a foreign role that stays in the list', function () {
    assignSync($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id]);
    expect(assignedRoles($this->target, $this->house))->toBe([$this->clerk->id, $this->foreign->id]);

    assignSync($this->actor, $this->target, $this->house, [(string) $this->helper->id, $this->foreign->id]);
    expect(assignedRoles($this->target, $this->house))->toBe([$this->helper->id, $this->foreign->id]);
});

it('rejects the whole change when a foreign role would be removed', function () {
    expectAssignRejected($this->actor, $this->target, $this->house, [$this->clerk->id]);
});

it('rejects the whole change when one added role is outside the list', function () {
    expectAssignRejected($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id, $this->manager->id]);
});

it('rejects unknown and malformed role ids', function (int|string $id) {
    expectAssignRejected($this->actor, $this->target, $this->house, [$this->foreign->id, $id]);
})->with([999999, 'abc', '1abc']);

it('allows assigning to a target without any role', function () {
    $this->target->rolesInHouse($this->house->id)->detach();

    assignSync($this->actor, $this->target, $this->house, [$this->clerk->id]);

    expect(assignedRoles($this->target, $this->house))->toBe([$this->clerk->id]);
});

it('does not apply a role of the actor from house B in house A', function () {
    $other = House::factory()->create();
    $broad = AccessRole::factory()->create();
    $extra = AccessRole::factory()->create();
    assignGrant($broad, $extra);
    $this->actor->houses()->attach($other->id);
    $this->actor->rolesInHouse($other->id)->attach($broad->id);

    expectAssignRejected($this->actor, $this->target, $this->house, [$this->foreign->id, $extra->id]);
});

it('rejects the own account', function () {
    assignGrant($this->manager, $this->manager);

    expectAssignRejected($this->actor, $this->actor, $this->house, [$this->manager->id, $this->clerk->id]);
});

it('rejects an admin target', function () {
    $this->target->forceFill(['is_admin' => true])->save();

    expectAssignRejected($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id]);
});

it('rejects a target outside the house', function () {
    expectAssignRejected($this->actor, User::factory()->create(), $this->house, [$this->clerk->id]);
});

it('rejects an inactive actor and an inactive house', function (string $what) {
    $what === 'actor'
        ? $this->actor->forceFill(['is_active' => false])->save()
        : $this->house->update(['is_active' => false]);

    expectAssignRejected($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id]);
})->with(['actor', 'house']);

it('needs the key and a target list of kind assign, even without a change', function (string $missing) {
    $missing === 'key'
        ? DB::table('access_role_permissions')->where('role_id', $this->manager->id)->delete()
        : DB::table('access_role_grants')->update(['kind' => 'rights']);

    expectAssignRejected($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id]);
    expectAssignRejected($this->actor, $this->target, $this->house, [$this->foreign->id]);
})->with(['key', 'list']);

it('lets an admin assign every role but never to an admin', function () {
    $admin = User::factory()->admin()->create();

    assignSync($admin, $this->target, $this->house, [$this->manager->id]);
    expect(assignedRoles($this->target, $this->house))->toBe([$this->manager->id])
        ->and(app(DelegationRules::class)->assignableRoleIds($admin, $this->target, $this->house->id))
        ->toEqualCanonicalizing(AccessRole::query()->pluck('id')->all());

    $this->target->forceFill(['is_admin' => true])->save();
    expectAssignRejected($admin, $this->target, $this->house, [$this->clerk->id]);
});

it('locks the actor as first statement', function () {
    DB::enableQueryLog();
    assignSync($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id]);
    $first = DB::getQueryLog()[0]['query'];
    DB::disableQueryLog();

    expect($first)->toStartWith('select * from `users`')->toEndWith('for update')
        ->toMatch('/in \(.*\b'.$this->actor->id.'\b.*\)/');
});

it('audits assigned and removed roles with actor and house', function () {
    assignSync($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id]);
    assignSync($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id]);
    assignSync($this->actor, $this->target, $this->house, [$this->foreign->id]);

    $audits = Audit::query()->where('auditable_type', $this->target->getMorphClass())
        ->where('auditable_id', $this->target->id)->where('event', 'like', 'role\_%')->orderBy('id')->get();
    $values = ['house_id' => $this->house->id, 'role_ids' => [$this->clerk->id]];

    expect($audits->pluck('event')->all())->toBe(['role_assigned', 'role_removed'])
        ->and($audits->pluck('user_id')->all())->toBe([$this->actor->id, $this->actor->id])
        ->and($audits[0]->new_values)->toEqual($values)
        ->and($audits[1]->old_values)->toEqual($values);
});

it('requires users.view in addition to users.roles.assign', function () {
    DB::table('access_role_permissions')->where(['role_id' => $this->manager->id, 'permission' => 'users.view'])->delete();

    expectAssignRejected($this->actor, $this->target, $this->house, [$this->foreign->id, $this->clerk->id]);
});
