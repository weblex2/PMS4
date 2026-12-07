<?php

use App\Actions\Rights\DelegationRules;
use App\Actions\Rights\SetUserHouseRight;
use App\Models\AccessRole;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->house = House::factory()->create();
    $this->clerk = AccessRole::factory()->create();
    $this->manager = AccessRole::factory()->withPermissions(['users.view', 'users.rights.manage'])->create();
    delegationGrant($this->manager, $this->clerk);

    $this->actor = User::factory()->withRoleIn($this->house, $this->manager)->create();
    $this->target = User::factory()->withRoleIn($this->house, $this->clerk)->create();
    $this->actingAs($this->actor);
});

function delegationGrant(AccessRole $role, AccessRole $target, string $kind = 'rights'): void
{
    DB::table('access_role_grants')->insert(['role_id' => $role->id, 'target_role_id' => $target->id, 'kind' => $kind]);
}

function delegationEffect(User $user, House $house, string $permission = 'audit.view'): ?string
{
    return DB::table('user_house_permissions')
        ->where(['user_id' => $user->id, 'house_id' => $house->id, 'permission' => $permission])
        ->value('effect');
}

function delegationSet(User $actor, User $target, House $house, ?string $effect, string $permission = 'audit.view'): void
{
    app(SetUserHouseRight::class)->handle($actor, $target, $house->id, $permission, $effect);
}

/** Abgelehnt heißt: Ausnahme, keine Zeile geändert, kein Audit-Eintrag. */
function expectRightRejected(User $actor, User $target, House $house, string $blocker): void
{
    expect(app(DelegationRules::class)->rightsBlocker($actor->fresh(), $target->fresh(), $house->id))->toBe($blocker);

    $rows = fn () => DB::table('user_house_permissions')->orderBy('user_id')->orderBy('house_id')->orderBy('permission')->get()->toJson();
    $before = [$rows(), Audit::query()->count()];

    foreach (['allow', 'deny', null] as $effect) {
        expect(fn () => delegationSet($actor, $target, $house, $effect))->toThrow(AuthorizationException::class);
    }

    expect([$rows(), Audit::query()->count()])->toBe($before);
}

it('sets deny, allow and back to role, also for a right the actor lacks', function () {
    expect(app(EffectivePermissions::class)->can($this->actor, $this->house->id, 'audit.view'))->toBeFalse();

    delegationSet($this->actor, $this->target, $this->house, 'deny');
    expect(delegationEffect($this->target, $this->house))->toBe('deny');

    delegationSet($this->actor, $this->target, $this->house, 'allow');
    expect(delegationEffect($this->target, $this->house))->toBe('allow');

    delegationSet($this->actor, $this->target, $this->house, null);
    expect(delegationEffect($this->target, $this->house))->toBeNull();
});

it('rejects the own account', function () {
    delegationGrant($this->manager, $this->manager);

    expectRightRejected($this->actor, $this->actor, $this->house, 'self');
});

it('rejects an admin target', function () {
    $this->target->forceFill(['is_admin' => true])->save();

    expectRightRejected($this->actor, $this->target, $this->house, 'admin');
});

it('rejects a house the actor does not belong to', function () {
    $foreign = House::factory()->create();
    $target = User::factory()->withRoleIn($foreign, $this->clerk)->create();

    expectRightRejected($this->actor, $target, $foreign, 'no_permission');
});

it('rejects an inactive house', function () {
    $this->house->update(['is_active' => false]);

    expectRightRejected($this->actor, $this->target, $this->house, 'no_permission');
});

it('rejects a target that is not a member of the house', function () {
    expectRightRejected($this->actor, User::factory()->create(), $this->house, 'no_permission');
});

it('rejects an actor whose right is personally denied', function () {
    DB::table('user_house_permissions')->insert([
        'user_id' => $this->actor->id, 'house_id' => $this->house->id,
        'permission' => 'users.rights.manage', 'effect' => 'deny',
    ]);

    expectRightRejected($this->actor, $this->target, $this->house, 'no_permission');
});

it('rejects target roles without the permission key', function () {
    DB::table('access_role_permissions')->where('role_id', $this->manager->id)->delete();

    expectRightRejected($this->actor, $this->target, $this->house, 'no_permission');
});

it('rejects the permission key without a target list of kind rights', function () {
    DB::table('access_role_grants')->update(['kind' => 'assign']);

    expectRightRejected($this->actor, $this->target, $this->house, 'not_manageable');
});

it('rejects a target without any role', function () {
    $this->target->rolesInHouse($this->house->id)->detach();

    expectRightRejected($this->actor, $this->target, $this->house, 'no_roles');
});

it('rejects mixed roles with one role outside the target list', function () {
    $this->target->rolesInHouse($this->house->id)->attach(AccessRole::factory()->create()->id);

    expectRightRejected($this->actor, $this->target, $this->house, 'not_manageable');
});

it('rejects an inactive actor', function () {
    $this->actor->forceFill(['is_active' => false])->save();

    expectRightRejected($this->actor, $this->target, $this->house, 'no_permission');
});

it('checks the stored actor, not the passed model', function () {
    $stale = $this->actor->fresh()->forceFill(['is_admin' => true]);
    $this->target->rolesInHouse($this->house->id)->detach();

    expect(fn () => delegationSet($stale, $this->target, $this->house, 'allow'))->toThrow(AuthorizationException::class);
    expect(delegationEffect($this->target, $this->house))->toBeNull();
});

it('takes the target list only from roles in the same house', function () {
    $other = House::factory()->create();
    $broad = AccessRole::factory()->create();
    $extra = AccessRole::factory()->create();
    delegationGrant($broad, $extra);
    $this->actor->houses()->attach($other->id);
    $this->actor->rolesInHouse($other->id)->attach($broad->id);
    $this->target->rolesInHouse($this->house->id)->attach($extra->id);

    expectRightRejected($this->actor, $this->target, $this->house, 'not_manageable');
});

it('unites the target lists of all actor roles in the house', function () {
    $second = AccessRole::factory()->create();
    $extra = AccessRole::factory()->create();
    delegationGrant($second, $extra);
    $this->actor->rolesInHouse($this->house->id)->attach($second->id);
    $this->target->rolesInHouse($this->house->id)->attach($extra->id);

    delegationSet($this->actor, $this->target, $this->house, 'allow');

    expect(delegationEffect($this->target, $this->house))->toBe('allow');
});

it('lets an admin act in every active house, also for a target without role', function () {
    $admin = User::factory()->admin()->create();
    $this->target->rolesInHouse($this->house->id)->detach();

    delegationSet($admin, $this->target, $this->house, 'allow');

    expect(delegationEffect($this->target, $this->house))->toBe('allow');
});

it('never lets an admin change an admin', function () {
    $admin = User::factory()->admin()->create();
    $this->target->forceFill(['is_admin' => true])->save();

    expectRightRejected($admin, $this->target, $this->house, 'admin');
});

it('rejects unknown permissions and effects', function () {
    expect(fn () => delegationSet($this->actor, $this->target, $this->house, 'allow', 'nope.nope'))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => delegationSet($this->actor, $this->target, $this->house, 'maybe'))
        ->toThrow(InvalidArgumentException::class);
    expect(DB::table('user_house_permissions')->count())->toBe(0);
});

it('locks actor and target as first statement', function () {
    DB::enableQueryLog();
    delegationSet($this->actor, $this->target, $this->house, 'allow');
    $first = DB::getQueryLog()[0]['query'];
    DB::disableQueryLog();

    expect($first)->toStartWith('select * from `users`')->toEndWith('for update')
        ->toContain('order by `id` asc')
        ->toMatch('/in \(.*\b'.$this->actor->id.'\b.*\)/');
});

it('audits set and cleared rights with actor and house, only on change', function () {
    delegationSet($this->actor, $this->target, $this->house, 'allow');
    delegationSet($this->actor, $this->target, $this->house, 'allow');
    delegationSet($this->actor, $this->target, $this->house, null);
    delegationSet($this->actor, $this->target, $this->house, null);

    $audits = Audit::query()->where('auditable_type', $this->target->getMorphClass())
        ->where('auditable_id', $this->target->id)->where('event', 'like', 'right\_%')->orderBy('id')->get();
    $base = ['house_id' => $this->house->id, 'permission' => 'audit.view'];

    expect($audits->pluck('event')->all())->toBe(['right_set', 'right_cleared'])
        ->and($audits->pluck('user_id')->all())->toBe([$this->actor->id, $this->actor->id])
        ->and($audits[0]->new_values)->toEqual($base + ['effect' => 'allow'])
        ->and($audits[1]->old_values)->toEqual($base + ['effect' => 'allow'])
        ->and($audits[1]->new_values)->toEqual($base + ['effect' => null]);
});

it('offers houses with a users right, admins all active houses', function () {
    $rules = app(DelegationRules::class);
    $without = House::factory()->create();
    $closed = House::factory()->create(['is_active' => false]);
    $this->actor->houses()->attach($without->id);
    $this->actor->houses()->attach($closed->id);
    $this->actor->rolesInHouse($closed->id)->attach($this->manager->id);

    expect($rules->housesFor($this->actor)->modelKeys())->toBe([$this->house->id])
        ->and($rules->housesFor(User::factory()->admin()->create())->modelKeys())
        ->toEqualCanonicalizing([$this->house->id, $without->id])
        ->and($rules->housesFor(User::factory()->admin()->inactive()->create())->modelKeys())->toBe([]);
});

it('requires users.view in addition to users.rights.manage', function () {
    DB::table('access_role_permissions')->where(['role_id' => $this->manager->id, 'permission' => 'users.view'])->delete();

    expect(app(DelegationRules::class)->rightsBlocker($this->actor->fresh(), $this->target->fresh(), $this->house->id))
        ->toBe('no_permission');
});
