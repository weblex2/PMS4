<?php

use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use App\Support\Rights\GlobalPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->houseA = House::factory()->create();
    $this->houseB = House::factory()->create();
    $this->translator = AccessRole::factory()->withPermissions(['translations.manage'])->create();
});

it('always allows active admins', function () {
    $admin = User::factory()->admin()->create();

    expect(GlobalPermission::can($admin, 'translations.manage'))->toBeTrue();
});

it('allows a role permission from any house, not only the current one', function () {
    $user = User::factory()->withRoleIn($this->houseB, $this->translator)->create();
    $user->houses()->attach($this->houseA->id);

    expect(GlobalPermission::can($user, 'translations.manage'))->toBeTrue();
});

it('allows a personal allow exception in one house', function () {
    $user = User::factory()->create();
    $user->houses()->attach($this->houseA->id);
    DB::table('user_house_permissions')->insert([
        'user_id' => $user->id, 'house_id' => $this->houseA->id, 'permission' => 'translations.manage', 'effect' => 'allow',
    ]);

    expect(GlobalPermission::can($user, 'translations.manage'))->toBeTrue();
});

it('denies users without the permission', function () {
    $user = User::factory()->withRoleIn($this->houseA, AccessRole::factory()->withPermissions(['users.view'])->create())->create();

    expect(GlobalPermission::can($user, 'translations.manage'))->toBeFalse();
});

it('denies inactive users, even admins', function () {
    $user = User::factory()->inactive()->withRoleIn($this->houseA, $this->translator)->create();
    $admin = User::factory()->admin()->inactive()->create();

    expect(GlobalPermission::can($user, 'translations.manage'))->toBeFalse()
        ->and(GlobalPermission::can($admin, 'translations.manage'))->toBeFalse();
});

it('ignores the permission in an inactive house', function () {
    $user = User::factory()->withRoleIn($this->houseA, $this->translator)->create();
    $this->houseA->forceFill(['is_active' => false])->save();

    expect(GlobalPermission::can($user, 'translations.manage'))->toBeFalse();
});

it('throws on authorize without the permission and passes with it', function () {
    $user = User::factory()->create();
    $allowed = User::factory()->withRoleIn($this->houseA, $this->translator)->create();

    GlobalPermission::authorize($allowed, 'translations.manage');

    expect(fn () => GlobalPermission::authorize($user, 'translations.manage'))->toThrow(AuthorizationException::class);
});

it('rejects unknown permission keys', function () {
    expect(fn () => GlobalPermission::can(User::factory()->admin()->create(), 'translations.nope'))
        ->toThrow(InvalidArgumentException::class);
});
