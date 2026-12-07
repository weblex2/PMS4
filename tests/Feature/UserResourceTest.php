<?php

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\House;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Filament::setCurrentPanel('admin');
});

function userFormData(array $override = []): array
{
    return array_merge([
        'first_name' => 'Rita',
        'name' => 'Rezeption',
        'email' => 'rita@example.com',
        'password' => 'geheim1234',
        'password_confirmation' => 'geheim1234',
        'roles' => [Role::Reception->value],
        'houses' => [],
        'locale' => 'en',
    ], $override);
}

it('lets admins open list, create and edit pages', function () {
    $user = User::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin/users')->assertOk()->assertSee('Benutzer')->assertSee('Verwaltung');
    $this->get('/admin/users/create')->assertOk();
    $this->get("/admin/users/{$user->id}/edit")->assertOk();
});

it('denies non-admin roles', function (Role $role) {
    $user = User::factory()->create();
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get('/admin/users')->assertForbidden();
    $this->get('/admin/users/create')->assertForbidden();
    $this->get("/admin/users/{$user->id}/edit")->assertForbidden();
    $this->get('/admin')->assertDontSee('/admin/users');
})->with([Role::Reception, Role::Housekeeping, Role::Accounting]);

it('creates a user with role, house and locale', function () {
    $house = House::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateUser::class)
        ->fillForm(userFormData(['houses' => [$house->id]]))
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Benutzer angelegt');

    $user = User::query()->where('email', 'rita@example.com')->firstOrFail();
    expect($user->hasRole(Role::Reception->value))->toBeTrue()
        ->and($user->houses()->pluck('houses.id')->all())->toBe([$house->id])
        ->and($user->locale)->toBe('en');
});

it('rejects a short password with the documented text', function () {
    $this->actingAs(User::factory()->admin()->create());

    $errors = Livewire::test(CreateUser::class)
        ->fillForm(userFormData(['password' => '1234567', 'password_confirmation' => '1234567']))
        ->call('create')
        ->assertHasFormErrors(['password'])
        ->errors();

    expect($errors->get('data.password'))->toContain('Das Passwort muss mindestens 8 Zeichen lang sein.');
    expect(User::query()->where('email', 'rita@example.com')->exists())->toBeFalse();
});

it('requires at least one role', function () {
    $this->actingAs(User::factory()->admin()->create());

    $errors = Livewire::test(CreateUser::class)
        ->fillForm(userFormData(['roles' => []]))
        ->call('create')
        ->assertHasFormErrors(['roles'])
        ->errors();

    expect($errors->get('data.roles'))->toContain('Bitte wählen Sie mindestens eine Rolle aus.');
});

it('updates another user and keeps the password when left empty', function () {
    $user = User::factory()->withRole(Role::Reception)->create();
    $hash = $user->password;
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['roles' => [Role::Housekeeping->value], 'password' => '', 'password_confirmation' => ''])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Benutzer gespeichert');

    $user->refresh();
    expect($user->hasRole(Role::Housekeeping->value))->toBeTrue()
        ->and($user->hasRole(Role::Reception->value))->toBeFalse()
        ->and($user->password)->toBe($hash);
});

it('fills roles and houses when editing', function () {
    $house = House::factory()->create();
    $user = User::factory()->withRole(Role::Accounting)->create();
    $user->houses()->attach($house->id);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->assertFormSet(['roles' => [Role::Accounting->value], 'houses' => [$house->id]]);
});

it('locks is_active and the admin role on the own record', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->assertFormFieldIsDisabled('is_active')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($admin->fresh()->is_active)->toBeTrue()
        ->and($admin->fresh()->hasRole(Role::Admin->value))->toBeTrue();
});

it('blocks a manipulated self deactivation on the server', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->set('data.is_active', false)
        ->call('save');

    expect($admin->fresh()->is_active)->toBeTrue();
});

it('blocks a manipulated removal of the own admin role on the server', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->set('data.roles', [Role::Reception->value])
        ->call('save');

    expect($admin->fresh()->hasRole(Role::Admin->value))->toBeTrue();
});

it('lists active and inactive houses with suffix', function () {
    House::factory()->create(['name' => 'Haus Aktiv']);
    House::factory()->create(['name' => 'Haus Alt', 'is_active' => false]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateUser::class)->assertFormFieldExists('houses', function ($field): bool {
        return collect($field->getOptions())->values()->all() === ['Haus Aktiv', 'Haus Alt (inaktiv)'];
    });
});

it('offers no delete action', function () {
    $user = User::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])->assertActionDoesNotExist('delete');
    Livewire::test(ListUsers::class)->assertTableActionDoesNotExist('delete');
});

it('renders english titles for english users', function () {
    $this->actingAs(User::factory()->admin()->create(['locale' => 'en']));

    $this->get('/admin/users')->assertOk()->assertSee('Users – PMS', false);
    $this->get('/admin/users/create')->assertSee('Preferences');
});
