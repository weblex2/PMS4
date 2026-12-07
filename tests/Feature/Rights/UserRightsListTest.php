<?php

use App\Filament\Pages\UserRights;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use App\Support\CurrentHouse;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->house = House::factory()->create(['name' => 'Alpha']);
    $this->other = House::factory()->create(['name' => 'Beta']);
    $this->viewer = AccessRole::factory()->withPermissions(['users.view'])->create(['name' => 'Leitung']);
    $this->delegate = User::factory()->withRoleIn($this->house, $this->viewer)->create();
    $this->member = User::factory()->withRoleIn($this->house, startRole('Housekeeping'))->create();
    $this->stranger = User::factory()->withRoleIn($this->other, startRole('Housekeeping'))->create();
    $this->admin = User::factory()->admin()->create();
    $this->admin->houses()->attach($this->house);
});

function listAs(User $actor, House $current)
{
    test()->actingAs($actor);
    app()->instance(CurrentHouse::class, new CurrentHouse($current));

    return Livewire::test(UserRights::class);
}

it('shows menu and page to admins and to holders of users.view', function (string $who) {
    $this->actingAs($who === 'admin' ? $this->admin : $this->delegate);

    $this->get('/admin')->assertOk()->assertSee('/admin/user-rights');
    $this->get('/admin/user-rights')->assertOk()->assertSee('Benutzerrechte');
})->with(['admin', 'delegate']);

it('hides menu and denies the page without users.view', function (array $keys) {
    $role = AccessRole::factory()->withPermissions($keys)->create();
    $this->actingAs(User::factory()->withRoleIn($this->house, $role)->create());

    $this->get('/admin')->assertOk()->assertDontSee('/admin/user-rights');
    $this->get('/admin/user-rights')->assertForbidden();
})->with([
    'nothing' => [[]],
    'only rights.manage' => [['users.rights.manage']],
    'only roles.assign' => [['users.roles.assign']],
]);

it('defaults to the current house and offers only houses with users.view', function () {
    $third = House::factory()->create(['name' => 'Gamma']);
    $this->delegate->houses()->attach($third);
    $this->delegate->rolesInHouse($third->id)->attach($this->viewer->id);
    $this->delegate->houses()->attach($this->other);
    $this->delegate->rolesInHouse($this->other->id)
        ->attach(AccessRole::factory()->withPermissions(['users.roles.assign'])->create()->id);

    $component = listAs($this->delegate, $third)->assertSet('houseId', $third->id);

    expect($component->instance()->houseOptions())->toBe([$this->house->id => 'Alpha', $third->id => 'Gamma']);
});

it('offers admins all active houses', function () {
    House::factory()->create(['name' => 'Zu', 'is_active' => false]);

    $component = listAs($this->admin, $this->other)->assertSet('houseId', $this->other->id);

    expect($component->instance()->houseOptions())->toBe([$this->house->id => 'Alpha', $this->other->id => 'Beta']);
});

it('takes the house from the query string', function () {
    $this->actingAs($this->admin);

    $this->get('/admin/user-rights?house='.$this->other->id)->assertOk()->assertSee($this->stranger->name);
});

it('denies a manipulated house id', function (string $value) {
    listAs($this->delegate, $this->house)
        ->set('houseId', $value === 'foreign' ? $this->other->id : $value)
        ->assertForbidden();
})->with(['foreign', '999999', 'abc']);

it('shows no data for a foreign house in the url', function () {
    $this->actingAs($this->delegate);

    $this->get('/admin/user-rights?house='.$this->other->id)
        ->assertForbidden()->assertDontSee($this->stranger->name);
});

it('lists a delegate only members of the house, without admins and email addresses', function () {
    listAs($this->delegate, $this->house)
        ->assertCanSeeTableRecords([$this->member, $this->delegate])
        ->assertCanNotSeeTableRecords([$this->stranger, $this->admin])
        ->assertDontSee($this->member->email)
        ->assertDontSee($this->admin->email);

    $this->get('/admin/user-rights')->assertOk()->assertDontSee($this->member->email);
});

it('shows name, roles in the house and the number of exceptions', function () {
    $this->member->houses()->attach($this->other);
    $this->member->rolesInHouse($this->other->id)->attach(startRole('Buchhaltung')->id);
    foreach (['users.view' => $this->house, 'audit.view' => $this->house, 'users.roles.assign' => $this->other] as $key => $house) {
        DB::table('user_house_permissions')->insert([
            'user_id' => $this->member->id, 'house_id' => $house->id, 'permission' => $key, 'effect' => 'allow',
        ]);
    }

    listAs($this->admin, $this->house)
        ->assertTableColumnStateSet('full_name', $this->member->getFilamentName(), $this->member)
        ->assertTableColumnStateSet('house_roles', ['Housekeeping'], $this->member)
        ->assertTableColumnStateSet('exceptions', 'Ausnahmen: 2', $this->member)
        ->assertTableColumnStateSet('exceptions', 'Keine', $this->delegate)
        ->assertTableColumnStateSet('house_roles', ['Administrator'], $this->admin);
});

it('searches first and last name only', function () {
    listAs($this->delegate, $this->house)
        ->searchTable($this->member->name)->assertCanSeeTableRecords([$this->member])
        ->searchTable($this->member->email)->assertCanNotSeeTableRecords([$this->member]);
});

it('links each row to rights and roles of the selected house', function () {
    listAs($this->delegate, $this->house)
        ->assertSee('Rechte und Rollen')
        ->assertSee('/admin/user-rights/'.$this->member->id.'?house='.$this->house->id);
});
