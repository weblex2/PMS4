<?php

use App\Filament\Resources\Roles\Pages\RolesMatrix;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use App\Support\Rights\PermissionCatalog;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

function toggleCell(AccessRole $role, string $row, bool $state)
{
    return Livewire::test(RolesMatrix::class)->call('updateTableColumnState', "role_{$role->id}", $row, $state);
}

it('shows one row per catalog key and one column per role, without an admin column', function () {
    $component = Livewire::test(RolesMatrix::class)
        ->assertSee('Benutzer ansehen')
        ->assertSee('Protokoll')
        ->assertSee('Administratoren haben immer alle Rechte und erscheinen deshalb nicht in der Matrix.')
        ->assertSee('Zurück zu den Rollen');

    expect($component->instance()->getTableRecords())->toHaveCount(count(PermissionCatalog::keys()));

    $columns = array_keys($component->instance()->getTable()->getColumns());
    $roleColumns = AccessRole::query()->orderBy('name')->pluck('id')->map(fn (int $id) => "role_{$id}")->all();

    expect($columns)->toBe(['permission', ...$roleColumns]);
});

it('labels every cell with right and role', function () {
    Livewire::test(RolesMatrix::class)
        ->assertSeeHtml('aria-label="„Benutzer ansehen“ für „Rezeption“"');
});

it('escapes role names', function () {
    AccessRole::create(['name' => '"><img src=x>']);

    Livewire::test(RolesMatrix::class)->assertDontSeeHtml('<img src=x>');
});

it('is linked from the role list and reachable for admins', function () {
    $this->get('/admin/roles')->assertOk()->assertSee('Zur Rechte-Matrix')->assertSee('/admin/roles/matrix');
    $this->get('/admin/roles/matrix')->assertOk()->assertSee('Rechte-Matrix');
});

it('saves a toggled cell and keeps user exceptions', function () {
    $role = startRole('Rezeption');
    $user = User::factory()->create();
    $house = House::factory()->create();
    $house->users()->attach($user);
    DB::table('user_house_permissions')->insert([
        'user_id' => $user->id, 'house_id' => $house->id, 'permission' => 'audit.view', 'effect' => 'deny',
    ]);

    toggleCell($role, 'audit__view', true)->assertNotified(
        Notification::make()->success()->duration(5000)
            ->title('Matrix gespeichert')
            ->body('„Audit-Log ansehen“ ist für „Rezeption“ jetzt erlaubt.'),
    );
    expect($role->permissionKeys())->toBe(['audit.view', 'masterdata.view', 'units.block', 'users.view']);

    toggleCell($role, 'users__view', false);
    expect($role->permissionKeys())->toBe(['audit.view', 'masterdata.view', 'units.block'])
        ->and(DB::table('user_house_permissions')->where('user_id', $user->id)->count())->toBe(1);
});

it('changes nothing and reports it when the action refuses the actor', function () {
    $role = startRole('Rezeption');
    $component = Livewire::test(RolesMatrix::class);
    $this->admin->forceFill(['is_active' => false])->save();

    $component->call('updateTableColumnState', "role_{$role->id}", 'audit__view', true)
        ->assertNotified('Keine Berechtigung');

    expect($role->permissionKeys())->toBe(['masterdata.view', 'units.block', 'users.view']);
});

it('rejects the update of an actor who lost the admin flag', function () {
    $role = startRole('Rezeption');
    $component = Livewire::test(RolesMatrix::class);
    $this->admin->forceFill(['is_admin' => false])->save();

    $component->call('updateTableColumnState', "role_{$role->id}", 'audit__view', true)
        ->assertForbidden();

    expect($role->permissionKeys())->toBe(['masterdata.view', 'units.block', 'users.view']);
});

it('forbids non-admins', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/roles/matrix')->assertForbidden();
});
