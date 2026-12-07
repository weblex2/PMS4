<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\House;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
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

it('denies non-admin roles', function (string $role) {
    $user = User::factory()->create();
    $this->actingAs(User::factory()->withRoleIn(House::factory()->create(), startRole($role))->create());

    $this->get('/admin/users')->assertForbidden();
    $this->get('/admin/users/create')->assertForbidden();
    $this->get("/admin/users/{$user->id}/edit")->assertForbidden();
    $this->get('/admin')->assertDontSee('/admin/users');
})->with(['Rezeption', 'Housekeeping', 'Buchhaltung']);

it('creates a user with house and locale and points to the rights page', function () {
    $house = House::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateUser::class)
        ->fillForm(userFormData(['houses' => [$house->id]]))
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified(Notification::make()->success()->title('Benutzer angelegt')
            ->body('Rollen je Haus vergeben Sie unter Benutzerrechte.'));

    $user = User::query()->where('email', 'rita@example.com')->firstOrFail();
    expect($user->rolesInHouse($house->id)->count())->toBe(0)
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

it('creates a user without role and house with a plain notification', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateUser::class)
        ->assertFormFieldDoesNotExist('roles')
        ->assertSee('Rollen je Haus vergeben Sie unter Benutzerrechte.')
        ->fillForm(userFormData())
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified(Notification::make()->success()->title('Benutzer angelegt'));

    $user = User::query()->where('email', 'rita@example.com')->firstOrFail();
    expect(DB::table('user_house_roles')->where('user_id', $user->id)->count())->toBe(0);
});

it('updates another user and keeps the password when left empty', function () {
    $house = House::factory()->create();
    $user = User::factory()->withRoleIn($house, startRole('Rezeption'))->create();
    $hash = $user->password;
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['name' => 'Neu', 'password' => '', 'password_confirmation' => ''])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Benutzer gespeichert');

    $user->refresh();
    expect($user->name)->toBe('Neu')
        ->and($user->rolesInHouse($house->id)->pluck('access_roles.id')->all())->toBe([startRole('Rezeption')->id])
        ->and($user->password)->toBe($hash);
});

it('fills houses when editing', function () {
    $house = House::factory()->create();
    $user = User::factory()->create();
    $user->houses()->attach($house->id);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->assertFormFieldDoesNotExist('roles')
        ->assertFormSet(['houses' => [$house->id]]);
});

it('locks is_active and the admin flag on the own record', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->assertFormFieldIsDisabled('is_active')
        ->assertFormFieldIsDisabled('is_admin')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($admin->fresh()->is_active)->toBeTrue()
        ->and($admin->fresh()->is_admin)->toBeTrue();
});

it('blocks a manipulated self deactivation on the server', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->set('data.is_active', false)
        ->call('save');

    expect($admin->fresh()->is_active)->toBeTrue();
});

it('blocks a manipulated removal of the own admin flag on the server', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->set('data.is_admin', false)
        ->call('save');

    expect($admin->fresh()->is_admin)->toBeTrue();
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
