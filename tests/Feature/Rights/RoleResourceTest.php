<?php

use App\Filament\Resources\Roles\AccessRoleResource;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

function assignRole(AccessRole $role): void
{
    $user = User::factory()->create(['first_name' => 'Erika', 'name' => 'Muster']);
    $house = House::factory()->create(['name' => 'Seehaus']);
    $house->users()->attach($user);
    DB::table('user_house_roles')->insert(['user_id' => $user->id, 'house_id' => $house->id, 'role_id' => $role->id]);
}

it('lets an admin open list, create and edit', function () {
    $this->get('/admin/roles')->assertOk()->assertSee('Rezeption');
    $this->get('/admin/roles/create')->assertOk();
    $this->get('/admin/roles/'.startRole('Rezeption')->id.'/edit')->assertOk();

    expect(AccessRoleResource::shouldRegisterNavigation() && AccessRoleResource::canAccess())->toBeTrue();
});

it('forbids non-admins and hides the menu entry', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/roles')->assertForbidden();
    $this->get('/admin/roles/create')->assertForbidden();
    $this->get('/admin/roles/'.startRole('Rezeption')->id.'/edit')->assertForbidden();

    expect(AccessRoleResource::canAccess())->toBeFalse()
        ->and(AccessRoleResource::canViewAny())->toBeFalse()
        ->and(AccessRoleResource::canCreate())->toBeFalse()
        ->and(AccessRoleResource::canEdit(startRole('Rezeption')))->toBeFalse()
        ->and(AccessRoleResource::canDelete(startRole('Rezeption')))->toBeFalse();
});

it('creates an empty role', function () {
    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'Teamleitung'])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Rolle angelegt');

    expect(startRole('Teamleitung')->permissionKeys())->toBe([]);
});

it('creates a copy with prefilled rights but without target roles', function () {
    $source = startRole('Rezeption');
    DB::table('access_role_grants')->insert(['role_id' => $source->id, 'target_role_id' => $source->id, 'kind' => 'rights']);

    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'Empfang'])
        ->fillForm(['copy_from' => $source->id])
        ->assertSchemaStateSet(['permissions.users' => ['users.view']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(startRole('Empfang')->permissionKeys())->toBe(['masterdata.view', 'units.block', 'users.view'])
        ->and(startRole('Empfang')->grantTargetIds('rights'))->toBe([]);
});

it('shows a field error for a duplicate name', function () {
    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'rezeption'])
        ->call('create')
        ->assertHasFormErrors(['name'])
        ->assertSee('Eine Rolle mit diesem Namen gibt es bereits.');
});

it('saves target roles and loads them again', function () {
    $role = startRole('Rezeption');
    $target = startRole('Housekeeping');

    Livewire::test(EditRole::class, ['record' => $role->id])
        ->fillForm([
            'name' => 'Empfang',
            'permissions.audit' => ['audit.view'],
            'grants_rights' => [$target->id],
            'grants_assign' => [$role->id, $target->id],
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Rolle gespeichert');

    expect($role->refresh()->name)->toBe('Empfang')
        ->and($role->permissionKeys())->toBe(['audit.view', 'masterdata.view', 'units.block', 'users.view'])
        ->and($role->grantTargetIds('rights'))->toBe([$target->id]);

    Livewire::test(EditRole::class, ['record' => $role->id])
        ->assertSchemaStateSet([
            'permissions.users' => ['users.view'],
            'permissions.audit' => ['audit.view'],
            'grants_rights' => [$target->id],
            'grants_assign' => collect([$role->id, $target->id])->sort()->values()->all(),
        ]);
});

it('copies a role from the list', function () {
    Livewire::test(ListRoles::class)
        ->callAction(TestAction::make('copy')->table(startRole('Rezeption')), ['name' => 'Nachtdienst'])
        ->assertHasNoFormErrors()
        ->assertNotified('Rolle angelegt');

    expect(startRole('Nachtdienst')->permissionKeys())->toBe(['masterdata.view', 'units.block', 'users.view']);
});

it('rejects a duplicate name in the copy modal', function () {
    Livewire::test(ListRoles::class)
        ->callAction(TestAction::make('copy')->table(startRole('Rezeption')), ['name' => 'Housekeeping'])
        ->assertHasFormErrors(['name']);
});

it('deletes an unassigned role', function () {
    $role = startRole('Housekeeping');

    Livewire::test(ListRoles::class)->callAction(TestAction::make('delete')->table($role));

    expect(AccessRole::query()->find($role->id))->toBeNull();
});

it('keeps an assigned role and lists the users', function (string $page) {
    $role = startRole('Housekeeping');
    assignRole($role);

    $component = $page === ListRoles::class
        ? Livewire::test($page)->callAction(TestAction::make('delete')->table($role))
        : Livewire::test($page, ['record' => $role->id])->callAction('delete');

    $component->assertNotified(
        Notification::make()->danger()->persistent()
            ->title('Rolle kann nicht gelöscht werden')
            ->body('Die Rolle „Housekeeping“ ist noch zugewiesen: Erika Muster (Seehaus). Entfernen Sie die Zuweisungen zuerst.'),
    );

    expect(AccessRole::query()->find($role->id))->not->toBeNull();
})->with([ListRoles::class, EditRole::class]);

it('shows the same role names in both languages', function () {
    $this->admin->update(['locale' => 'en']);

    $this->get('/admin/roles')->assertOk()->assertSee('Roles')->assertSee('Rezeption')->assertSee('Buchhaltung');
});
