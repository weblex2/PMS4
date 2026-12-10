<?php

use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Support\Facades\DB;

function rights(): EffectivePermissions
{
    return app(EffectivePermissions::class);
}

function roleWith(string ...$keys): AccessRole
{
    return AccessRole::factory()->withPermissions($keys)->create();
}

function setException(User $user, House $house, string $permission, string $effect): void
{
    DB::table('user_house_permissions')->insert([
        'user_id' => $user->id, 'house_id' => $house->id, 'permission' => $permission, 'effect' => $effect,
    ]);
}

function makeAdmin(User $user): User
{
    $user->forceFill(['is_admin' => true])->save();

    return $user;
}

beforeEach(function () {
    $this->house = House::factory()->create();
});

it('grants a role permission only in its house', function () {
    $other = House::factory()->create();
    $user = User::factory()->withRoleIn($this->house, roleWith('users.view'))->create();
    $user->houses()->attach($other->id);

    expect(rights()->can($user, $this->house->id, 'users.view'))->toBeTrue()
        ->and(rights()->can($user, $other->id, 'users.view'))->toBeFalse();
});

it('adds up several roles in a house', function () {
    $user = User::factory()
        ->withRoleIn($this->house, roleWith('users.view'))
        ->withRoleIn($this->house, roleWith('audit.view'))
        ->create();

    expect(rights()->can($user, $this->house->id, 'users.view'))->toBeTrue()
        ->and(rights()->can($user, $this->house->id, 'audit.view'))->toBeTrue()
        ->and(rights()->can($user, $this->house->id, 'users.roles.assign'))->toBeFalse();
});

it('gives members without a role nothing', function () {
    $user = User::factory()->create();
    $user->houses()->attach($this->house->id);

    expect(rights()->canAny($user, $this->house->id, ['users.view', 'users.rights.manage', 'users.roles.assign', 'audit.view']))->toBeFalse();
});

it('lets a personal deny beat every role', function () {
    $user = User::factory()
        ->withRoleIn($this->house, roleWith('users.view'))
        ->withRoleIn($this->house, roleWith('users.view'))
        ->create();
    setException($user, $this->house, 'users.view', 'deny');

    expect(rights()->can($user, $this->house->id, 'users.view'))->toBeFalse();
});

it('grants a personal allow without a role', function () {
    $user = User::factory()->create();
    $user->houses()->attach($this->house->id);
    setException($user, $this->house, 'audit.view', 'allow');

    expect(rights()->can($user, $this->house->id, 'audit.view'))->toBeTrue()
        ->and(rights()->can($user, $this->house->id, 'users.view'))->toBeFalse();
});

it('applies role changes immediately and keeps exceptions', function () {
    $role = roleWith('users.view');
    $user = User::factory()->withRoleIn($this->house, $role)->create();
    setException($user, $this->house, 'users.view', 'deny');

    expect(rights()->can($user, $this->house->id, 'audit.view'))->toBeFalse();

    DB::table('access_role_permissions')->insert(['role_id' => $role->id, 'permission' => 'audit.view']);

    expect(rights()->can($user, $this->house->id, 'audit.view'))->toBeTrue()
        ->and(rights()->can($user, $this->house->id, 'users.view'))->toBeFalse();

    DB::table('access_role_permissions')->where('role_id', $role->id)->delete();

    expect(rights()->can($user, $this->house->id, 'audit.view'))->toBeFalse();
});

it('denies non-members, inactive houses and inactive users', function () {
    $role = roleWith('users.view');
    $user = User::factory()->withRoleIn($this->house, $role)->create();
    $stranger = User::factory()->create();
    $inactive = User::factory()->inactive()->withRoleIn($this->house, $role)->create();

    expect(rights()->can($stranger, $this->house->id, 'users.view'))->toBeFalse()
        ->and(rights()->can($inactive, $this->house->id, 'users.view'))->toBeFalse()
        ->and(rights()->can($user, 999999, 'users.view'))->toBeFalse();

    $this->house->update(['is_active' => false]);

    expect(rights()->can($user, $this->house->id, 'users.view'))->toBeFalse();
});

it('gives an active admin every right regardless of exceptions and membership', function () {
    $member = makeAdmin(User::factory()->create());
    $member->houses()->attach($this->house->id);
    setException($member, $this->house, 'users.view', 'deny');
    $outsider = makeAdmin(User::factory()->create());

    foreach (['users.view', 'users.rights.manage', 'users.roles.assign', 'audit.view'] as $key) {
        expect(rights()->can($member, $this->house->id, $key))->toBeTrue()
            ->and(rights()->can($outsider, $this->house->id, $key))->toBeTrue();
    }
});

it('denies admins in inactive or missing houses and when inactive', function () {
    $admin = makeAdmin(User::factory()->create());
    $inactiveAdmin = makeAdmin(User::factory()->inactive()->create());
    $closed = House::factory()->create(['is_active' => false]);

    expect(rights()->can($admin, $closed->id, 'users.view'))->toBeFalse()
        ->and(rights()->can($admin, 999999, 'users.view'))->toBeFalse()
        ->and(rights()->can($inactiveAdmin, $this->house->id, 'users.view'))->toBeFalse();
});

it('throws on unknown keys', function () {
    $admin = makeAdmin(User::factory()->create());

    expect(fn () => rights()->can($admin, $this->house->id, 'users.delete'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => rights()->canAny($admin, $this->house->id, ['users.view', 'users.veiw']))->toThrow(InvalidArgumentException::class);
});

it('returns the role ids of a house', function () {
    $role = roleWith();
    $user = User::factory()->withRoleIn($this->house, $role)->create();
    $other = House::factory()->create();

    expect(rights()->roleIds($user, $this->house->id))->toBe([$role->id])
        ->and(rights()->roleIds($user, $other->id))->toBe([]);
});

it('explains every catalog key', function () {
    $first = AccessRole::factory()->withPermissions(['users.view'])->create(['name' => 'Alpha']);
    $second = AccessRole::factory()->withPermissions(['users.view', 'audit.view'])->create(['name' => 'Beta']);
    $user = User::factory()->withRoleIn($this->house, $first)->withRoleIn($this->house, $second)->create();
    setException($user, $this->house, 'users.view', 'deny');
    setException($user, $this->house, 'users.roles.assign', 'allow');

    expect(rights()->explain($user, $this->house->id))->toBe([
        'users.view' => ['effect' => 'deny', 'roles' => ['Alpha', 'Beta'], 'allowed' => false],
        'users.rights.manage' => ['effect' => null, 'roles' => [], 'allowed' => false],
        'users.roles.assign' => ['effect' => 'allow', 'roles' => [], 'allowed' => true],
        'audit.view' => ['effect' => null, 'roles' => ['Beta'], 'allowed' => true],
        'masterdata.view' => ['effect' => null, 'roles' => [], 'allowed' => false],
        'masterdata.manage' => ['effect' => null, 'roles' => [], 'allowed' => false],
        'units.block' => ['effect' => null, 'roles' => [], 'allowed' => false],
        'translations.manage' => ['effect' => null, 'roles' => [], 'allowed' => false],
    ]);
});
