<?php

use App\Actions\Users\CreateUser;
use App\Actions\Users\SetUserActive;
use App\Actions\Users\UpdateUser;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->seed(RoleSeeder::class));

function userData(array $data = []): array
{
    return array_merge([
        'first_name' => 'Erika', 'name' => 'Erika Muster',
        'email' => 'erika@example.test',
        'password' => 'geheim1234',
        'password_confirmation' => 'geheim1234',
        'roles' => ['reception'],
        'houses' => [],
        'locale' => 'de',
    ], $data);
}

function actingAdmin(): User
{
    return User::factory()->admin()->create();
}

function makeHouse(string $name, bool $active = true): House
{
    return House::factory()->create(['name' => $name, 'is_active' => $active]);
}

function errorsOf(callable $fn): array
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('creates a user with roles, houses and hashed password', function () {
    $a = makeHouse('A');
    $b = makeHouse('B', false);

    $user = app(CreateUser::class)->handle(actingAdmin(), userData(['houses' => [$a->id, $b->id], 'locale' => 'en']));

    expect($user->exists)->toBeTrue()
        ->and(Hash::check('geheim1234', $user->fresh()->password))->toBeTrue()
        ->and($user->getRoleNames()->all())->toBe(['reception'])
        ->and($user->houses()->pluck('houses.id')->sort()->values()->all())->toBe([$a->id, $b->id])
        ->and($user->fresh()->is_active)->toBeTrue()
        ->and($user->fresh()->locale)->toBe('en');
});

it('rejects invalid create input', function (array $data, string $key, ?string $message) {
    $errors = errorsOf(fn () => app(CreateUser::class)->handle(actingAdmin(), userData($data)));

    expect($errors)->toHaveKey($key);
    if ($message) {
        expect($errors[$key][0])->toBe($message);
    }
    expect(User::query()->where('is_admin', false)->count())->toBe(0);
})->with([
    'password short' => [['password' => '1234567', 'password_confirmation' => '1234567'], 'password', 'Das Passwort muss mindestens 8 Zeichen lang sein.'],
    'password mismatch' => [['password_confirmation' => 'anders1234'], 'password', null],
    'admin is no role' => [['roles' => ['admin']], 'roles.0', null],
    'role unknown' => [['roles' => ['superuser']], 'roles.0', null],
    'house unknown' => [['houses' => [999999]], 'houses.0', null],
    'locale' => [['locale' => 'fr'], 'locale', null],
    'name missing' => [['name' => ''], 'name', null],
]);

it('rejects a duplicate email', function () {
    User::factory()->create(['email' => 'erika@example.test']);

    $errors = errorsOf(fn () => app(CreateUser::class)->handle(actingAdmin(), userData()));

    expect($errors)->toHaveKey('email');
});

it('audits roles and houses on create without password', function () {
    $a = makeHouse('A');

    $user = app(CreateUser::class)->handle(actingAdmin(), userData(['roles' => ['reception', 'accounting'], 'houses' => [$a->id]]));

    $roles = Audit::query()->where('event', 'roles_synced')->where('auditable_id', $user->id)->first();
    $houses = Audit::query()->where('event', 'houses_synced')->where('auditable_id', $user->id)->first();
    expect($roles->new_values)->toBe(['accounting', 'reception'])
        ->and($houses->new_values)->toBe([$a->id]);

    foreach (Audit::all() as $audit) {
        expect(json_encode([$audit->old_values, $audit->new_values]))->not->toContain('password');
    }
});

it('leaves no half-created user when the sync fails', function () {
    $user = null;
    // Rolle existiert nicht in der DB -> syncRoles wirft nach dem Anlegen.
    Spatie\Permission\Models\Role::query()->where('name', 'reception')->delete();
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    try {
        $user = app(CreateUser::class)->handle(actingAdmin(), userData());
    } catch (Throwable) {
    }

    expect($user)->toBeNull()
        ->and(User::query()->where('email', 'erika@example.test')->exists())->toBeFalse();
});

it('updates name and keeps the password when empty', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->withRole(App\Enums\Role::Reception)->create(['email' => 'u@example.test']);
    $hash = $user->password;

    app(UpdateUser::class)->handle($admin, $user, [
        'first_name' => 'Erika', 'name' => 'Neu', 'email' => 'u@example.test', 'password' => '', 'password_confirmation' => '',
        'locale' => 'de', 'roles' => ['reception'], 'houses' => [],
    ]);

    expect($user->fresh()->name)->toBe('Neu')
        ->and($user->fresh()->password)->toBe($hash);
});

it('changes the password when given', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->withRole(App\Enums\Role::Reception)->create();

    app(UpdateUser::class)->handle($admin, $user, [
        'first_name' => 'Erika', 'name' => $user->name, 'email' => $user->email, 'password' => 'neuespass1', 'password_confirmation' => 'neuespass1',
        'locale' => 'de', 'roles' => ['reception'], 'houses' => [],
    ]);

    expect(Hash::check('neuespass1', $user->fresh()->password))->toBeTrue();
});

it('rejects a too short new password on update', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->withRole(App\Enums\Role::Reception)->create();

    $errors = errorsOf(fn () => app(UpdateUser::class)->handle($admin, $user, [
        'first_name' => 'Erika', 'name' => $user->name, 'email' => $user->email, 'password' => '123', 'password_confirmation' => '123',
        'locale' => 'de', 'roles' => ['reception'],
    ]));

    expect($errors)->toHaveKey('password');
});

it('blocks self deactivation and removing the own admin flag', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->admin()->create();
    $base = ['first_name' => 'Erika', 'name' => $admin->name, 'email' => $admin->email, 'locale' => 'de', 'houses' => []];

    $e1 = errorsOf(fn () => app(UpdateUser::class)->handle($admin, $admin, array_merge($base, ['is_active' => false])));
    $e2 = errorsOf(fn () => app(UpdateUser::class)->handle($admin, $admin, array_merge($base, ['is_admin' => false])));

    expect($e1)->toHaveKey('is_active')
        ->and($e1['is_active'][0])->toBe(__('pms.user.helpers.self_deactivate'))
        ->and($e2)->toHaveKey('is_admin')
        ->and($e2['is_admin'][0])->toBe(__('pms.user.helpers.self_is_admin'))
        ->and($admin->fresh()->is_active)->toBeTrue()
        ->and($admin->fresh()->is_admin)->toBeTrue();
});

it('lets another admin deactivate and demote an admin', function () {
    $actor = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();

    app(UpdateUser::class)->handle($actor, $other, [
        'first_name' => 'Erika', 'name' => $other->name, 'email' => $other->email, 'locale' => 'de',
        'is_active' => false, 'is_admin' => false, 'roles' => ['reception'], 'houses' => [],
    ]);

    expect($other->fresh()->is_active)->toBeFalse()
        ->and($other->fresh()->is_admin)->toBeFalse()
        ->and($other->fresh()->getRoleNames()->all())->toBe(['reception']);
});

it('sets active with self protection', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->create();

    expect(errorsOf(fn () => app(SetUserActive::class)->handle($admin, $admin, false)))->toHaveKey('is_active');

    app(SetUserActive::class)->handle($admin, $other, false);
    expect($other->fresh()->is_active)->toBeFalse();

    app(SetUserActive::class)->handle($admin, $other, true);
    expect($other->fresh()->is_active)->toBeTrue();
});

it('audits role and house changes only when something changes', function () {
    $admin = User::factory()->admin()->create();
    $a = makeHouse('A');
    $b = makeHouse('B');
    $user = app(CreateUser::class)->handle(actingAdmin(), userData(['houses' => [$a->id]]));
    Audit::query()->where('auditable_id', $user->id)->whereIn('event', ['roles_synced', 'houses_synced'])->count();
    $before = Audit::query()->whereIn('event', ['roles_synced', 'houses_synced'])->count();

    $same = ['first_name' => 'Erika', 'name' => $user->name, 'email' => $user->email, 'locale' => 'de', 'roles' => ['reception'], 'houses' => [$a->id]];
    app(UpdateUser::class)->handle($admin, $user, $same);
    expect(Audit::query()->whereIn('event', ['roles_synced', 'houses_synced'])->count())->toBe($before);

    app(UpdateUser::class)->handle($admin, $user, array_merge($same, ['roles' => ['accounting', 'reception'], 'houses' => [$b->id, $a->id]]));

    $roles = Audit::query()->where('event', 'roles_synced')->latest('id')->first();
    $houses = Audit::query()->where('event', 'houses_synced')->latest('id')->first();
    expect($roles->old_values)->toBe(['reception'])
        ->and($roles->new_values)->toBe(['accounting', 'reception'])
        ->and($houses->old_values)->toBe([$a->id])
        ->and($houses->new_values)->toBe([$a->id, $b->id]);

    foreach (Audit::all() as $audit) {
        expect(json_encode([$audit->old_values, $audit->new_values]))->not->toContain('password');
    }
});
