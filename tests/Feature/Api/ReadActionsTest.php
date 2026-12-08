<?php

use App\Actions\Houses\VisibleHouses;
use App\Actions\Rights\HouseUsers;
use App\Actions\Users\UserDirectory;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

it('shows an admin all houses including inactive ones', function () {
    $admin = User::factory()->admin()->create();
    $active = House::factory()->create();
    $inactive = House::factory()->create(['is_active' => false]);

    expect(app(VisibleHouses::class)->query($admin)->pluck('id')->all())
        ->toEqualCanonicalizing([$active->id, $inactive->id])
        ->and(app(VisibleHouses::class)->find($admin, $inactive->id)->is($inactive))->toBeTrue();
});

it('shows others only their active houses', function () {
    $own = House::factory()->create();
    $ownInactive = House::factory()->create(['is_active' => false]);
    House::factory()->create();
    $user = User::factory()->create();
    $user->houses()->sync([$own->id, $ownInactive->id]);

    expect(app(VisibleHouses::class)->query($user)->pluck('id')->all())->toBe([$own->id])
        ->and(app(VisibleHouses::class)->find($user, $own->id)->is($own))->toBeTrue();
});

it('treats unknown and foreign houses alike', function () {
    $user = User::factory()->create();
    $foreign = House::factory()->create();

    expect(fn () => app(VisibleHouses::class)->find($user, $foreign->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(VisibleHouses::class)->find($user, 999999))->toThrow(AuthorizationException::class)
        ->and(fn () => app(VisibleHouses::class)->find(User::factory()->admin()->create(), 999999))
        ->toThrow(AuthorizationException::class);
});

it('shows an inactive actor no houses', function () {
    $house = House::factory()->create();
    $admin = User::factory()->admin()->inactive()->create();
    $admin->houses()->sync([$house->id]);

    expect(app(VisibleHouses::class)->query($admin)->count())->toBe(0)
        ->and(fn () => app(VisibleHouses::class)->find($admin, $house->id))->toThrow(AuthorizationException::class);
});

it('lists users for an active admin only', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->create();

    expect(app(UserDirectory::class)->query($admin)->count())->toBe(2)
        ->and(app(UserDirectory::class)->find($admin, $other->id)->is($other))->toBeTrue()
        ->and(fn () => app(UserDirectory::class)->find($admin, 999999))->toThrow(ModelNotFoundException::class);
});

it('denies the user directory before searching', function (Closure $makeActor) {
    $actor = $makeActor();

    expect(fn () => app(UserDirectory::class)->query($actor))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UserDirectory::class)->find($actor, 999999))->toThrow(AuthorizationException::class);
})->with([
    'no admin' => [fn () => User::factory()->create()],
    'inactive admin' => [fn () => User::factory()->admin()->inactive()->create()],
]);

it('lists house users only with users.view', function () {
    $house = House::factory()->create();
    $reader = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['audit.view'])->create())->create();

    expect(app(HouseUsers::class)->viewableHouses($reader))->toBeEmpty()
        ->and(fn () => app(HouseUsers::class)->query($reader, $house->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(HouseUsers::class)->find($reader, $house->id, $reader->id))->toThrow(AuthorizationException::class);
});

it('hides admins and outsiders from non-admins', function () {
    $house = House::factory()->create();
    $other = House::factory()->create();
    $role = AccessRole::factory()->withPermissions(['users.view'])->create();
    $reader = User::factory()->withRoleIn($house, $role)->create();
    $member = User::factory()->create();
    $member->houses()->sync([$house->id]);
    $admin = User::factory()->admin()->create();
    $admin->houses()->sync([$house->id]);
    $outsider = User::factory()->create();
    $outsider->houses()->sync([$other->id]);
    $users = app(HouseUsers::class);

    expect($users->viewableHouses($reader)->pluck('id')->all())->toBe([$house->id])
        ->and($users->query($reader, $house->id)->pluck('id')->all())->toEqualCanonicalizing([$reader->id, $member->id])
        ->and($users->find($reader, $house->id, $member->id)->is($member))->toBeTrue()
        ->and(fn () => $users->find($reader, $house->id, $admin->id))->toThrow(AuthorizationException::class)
        ->and(fn () => $users->find($reader, $house->id, $outsider->id))->toThrow(AuthorizationException::class)
        ->and(fn () => $users->find($reader, $house->id, 999999))->toThrow(AuthorizationException::class)
        ->and($users->find($admin, $house->id, $admin->id)->is($admin))->toBeTrue();
});
