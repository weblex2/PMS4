<?php

use App\Filament\Pages\EditUserRights;
use App\Models\AccessRole;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->house = House::factory()->create(['name' => 'Alpha']);
    $this->clerk = AccessRole::factory()->withPermissions(['audit.view'])->create(['name' => 'Empfang']);
    $this->foreign = AccessRole::factory()->create(['name' => 'Nachtdienst']);
    $this->manager = AccessRole::factory()
        ->withPermissions(['users.view', 'users.rights.manage', 'users.roles.assign'])
        ->create(['name' => 'Teamleitung']);
    foreach (['rights', 'assign'] as $kind) {
        DB::table('access_role_grants')->insert(['role_id' => $this->manager->id, 'target_role_id' => $this->clerk->id, 'kind' => $kind]);
    }
    $this->delegate = User::factory()->withRoleIn($this->house, $this->manager)->create();
    $this->target = User::factory()->withRoleIn($this->house, $this->clerk)->create();
    $this->admin = User::factory()->admin()->create();
});

function editAs(User $actor, User $target, ?House $house = null)
{
    test()->actingAs($actor);

    return Livewire::withQueryParams(['house' => ($house ?? test()->house)->id])
        ->test(EditUserRights::class, ['user' => (string) $target->id]);
}

function editSnapshot(): string
{
    return DB::table('user_house_permissions')->orderBy('user_id')->orderBy('permission')->get(['user_id', 'house_id', 'permission', 'effect'])->toJson()
        .DB::table('user_house_roles')->orderBy('user_id')->orderBy('role_id')->get()->toJson();
}

function editRoleIds(User $user): array
{
    return DB::table('user_house_roles')->where(['user_id' => $user->id, 'house_id' => test()->house->id])
        ->orderBy('role_id')->pluck('role_id')->all();
}

function editException(User $user, string $permission, string $effect): void
{
    DB::table('user_house_permissions')->insert([
        'user_id' => $user->id, 'house_id' => test()->house->id, 'permission' => $permission, 'effect' => $effect,
    ]);
}

it('opens under the url with house and shows name and house, never the email', function () {
    $this->actingAs($this->delegate)
        ->get("/admin/user-rights/{$this->target->id}?house={$this->house->id}")
        ->assertOk()
        ->assertSee('Rechte und Rollen')
        ->assertSee("{$this->target->getFilamentName()} in Alpha")
        ->assertSee(['Rollen speichern', 'Rechte speichern'])
        ->assertDontSee($this->target->email);
});

it('is not in the navigation', function () {
    expect(EditUserRights::shouldRegisterNavigation())->toBeFalse();
});

it('forbids without users.view, for foreign targets and for admin targets', function (string $case) {
    $actor = $this->delegate;
    $target = $this->target;
    $house = $this->house;

    match ($case) {
        'no right' => $actor = User::factory()->withRoleIn($house, $this->clerk)->create(),
        'only delegation rights' => $actor = User::factory()->withRoleIn($house, AccessRole::factory()
            ->withPermissions(['users.rights.manage', 'users.roles.assign'])->create())->create(),
        'foreign house' => $house = House::factory()->create(),
        'target outside house' => $target = User::factory()->create(),
        'admin target' => $this->admin->houses()->attach($house),
    };
    if ($case === 'admin target') {
        $target = $this->admin;
    }

    $this->actingAs($actor)->get("/admin/user-rights/{$target->id}?house={$house->id}")->assertForbidden();
})->with(['no right', 'only delegation rights', 'foreign house', 'target outside house', 'admin target']);

it('forbids a missing house and an unknown user', function () {
    $this->actingAs($this->admin);

    $this->get("/admin/user-rights/{$this->target->id}")->assertForbidden();
    $this->get("/admin/user-rights/999999?house={$this->house->id}")->assertForbidden();
});

it('locks house and target', function (string $property) {
    editAs($this->delegate, $this->target)->set($property, 999);
})->with(['houseId', 'userId'])->throws(Exception::class, 'locked');

it('forbids further requests once users.view is lost', function () {
    $component = editAs($this->delegate, $this->target);
    $this->delegate->rolesInHouse($this->house->id)->detach();
    editException($this->target, 'users.view', 'allow');
    $before = editSnapshot();

    $component->call('saveRights')->assertForbidden();

    expect(editSnapshot())->toBe($before);
});

it('shows admins only the callout for an admin target', function () {
    $other = User::factory()->admin()->create();
    $other->houses()->attach($this->house);

    editAs($this->admin, $other)
        ->assertSee('Administratoren haben immer alle Rechte in allen Häusern.')
        ->assertDontSee(['Rollen speichern', 'Rechte speichern', 'Wie Rolle'])
        ->call('saveRoles')->assertNotified('Keine Berechtigung');
});

it('disables everything on the own account', function () {
    $component = editAs($this->delegate, $this->delegate)
        ->assertSee('Ihre eigenen Rechte können Sie nicht ändern.')
        ->assertFormFieldDisabled('roles', 'rolesForm')
        ->assertFormFieldDisabled('users__view', 'rightsForm');
    $before = editSnapshot();

    $component->set('rolesData.roles', [])->call('saveRoles')->assertNotified('Keine Berechtigung');
    $component->set('rightsData.audit__view', 'allow')->call('saveRights')->assertNotified('Keine Berechtigung');

    expect(editSnapshot())->toBe($before);
});

it('explains a target without roles and locks the rights for delegates only', function () {
    $this->target->rolesInHouse($this->house->id)->detach();

    editAs($this->delegate, $this->target)
        ->assertSee('Dieser Benutzer hat in diesem Haus noch keine Rolle.')
        ->assertFormFieldDisabled('audit__view', 'rightsForm')
        ->assertFormFieldEnabled('roles', 'rolesForm')
        ->set('rightsData.audit__view', 'allow')->call('saveRights')->assertNotified('Keine Berechtigung');

    editAs($this->admin, $this->target)
        ->assertDontSee('noch keine Rolle')
        ->assertFormFieldEnabled('audit__view', 'rightsForm');
});

it('explains a role outside the target list and rejects saving rights', function () {
    $this->target->rolesInHouse($this->house->id)->attach($this->foreign->id);
    $before = editSnapshot();

    editAs($this->delegate, $this->target)
        ->assertSee('Mindestens eine seiner Rollen in diesem Haus ist nicht in Ihrer Zielliste.')
        ->assertDontSee('die Sie selbst nicht besitzen')
        ->assertFormFieldDisabled('audit__view', 'rightsForm')
        ->set('rightsData.audit__view', 'deny')->call('saveRights')->assertNotified('Keine Berechtigung');

    expect(editSnapshot())->toBe($before);
});

it('shows the escalation notice to delegates only', function () {
    editAs($this->delegate, $this->target)->assertSee('Sie können Rechte vergeben, die Sie selbst nicht besitzen.');
    editAs($this->admin, $this->target)->assertDontSee('die Sie selbst nicht besitzen');
});

it('marks roles the actor may not assign', function () {
    editAs($this->delegate, $this->target)->assertSee('Diese Rolle dürfen Sie nicht zuweisen.');
    editAs($this->admin, $this->target)->assertDontSee('Diese Rolle dürfen Sie nicht zuweisen.');
});

it('keeps existing roles that cannot be assigned when saving roles', function (bool $sent) {
    $this->target->rolesInHouse($this->house->id)->attach($this->foreign->id);

    editAs($this->delegate, $this->target)
        ->set('rolesData.roles', $sent ? [(string) $this->foreign->id] : [])
        ->call('saveRoles')
        ->assertNotified('Rollen gespeichert');

    expect(editRoleIds($this->target))->toBe([$this->foreign->id]);
})->with(['disabled value sent' => true, 'disabled value missing' => false]);

it('rejects manipulated role ids', function (string $value) {
    $id = $value === 'foreign' ? (string) $this->foreign->id : $value;
    $before = editSnapshot();

    editAs($this->delegate, $this->target)
        ->set('rolesData.roles', [(string) $this->clerk->id, $id])
        ->call('saveRoles')
        ->assertNotified('Keine Berechtigung')
        ->assertSet('rolesData.roles', [(string) $this->clerk->id]);

    expect(editSnapshot())->toBe($before);
})->with(['foreign', '999999', 'abc']);

it('saves only the changed rights', function () {
    $component = editAs($this->delegate, $this->target);
    // Zwischenzeitliche Änderung an einem anderen Recht darf nicht überschrieben werden.
    editException($this->target, 'users.view', 'allow');

    $component->set('rightsData.audit__view', 'deny')
        ->assertSee('Ungespeicherte Änderungen')
        ->call('saveRights')
        ->assertNotified('Rechte gespeichert')
        ->assertRedirect();

    expect(DB::table('user_house_permissions')->orderBy('permission')->pluck('effect', 'permission')->all())
        ->toBe(['audit.view' => 'deny', 'users.view' => 'allow'])
        ->and(Audit::query()->where('event', 'right_set')->count())->toBe(1);
});

it('removes an exception with "as role"', function () {
    editException($this->target, 'audit.view', 'deny');

    editAs($this->delegate, $this->target)
        ->assertSet('rightsData.audit__view', 'deny')
        ->set('rightsData.audit__view', 'role')
        ->call('saveRights');

    expect(DB::table('user_house_permissions')->count())->toBe(0);
});

it('rejects manipulated rights values', function (string $path, mixed $value) {
    $before = editSnapshot();

    editAs($this->delegate, $this->target)
        ->set('rightsData.users__view', 'allow')
        ->set($path, $value)
        ->call('saveRights')
        ->assertNotified('Keine Berechtigung')
        ->assertSet('rightsData.users__view', 'role');

    expect(editSnapshot())->toBe($before);
})->with([
    'unknown key' => ['rightsData.houses__delete', 'allow'],
    'unknown effect' => ['rightsData.audit__view', 'always'],
    'array' => ['rightsData.audit__view', ['allow']],
]);

it('shows the result of the selection live and the origin of the stored state', function () {
    // Nur audit.view kommt aus einer Rolle.
    $component = editAs($this->admin, $this->target)
        ->assertSee('Rolle: Empfang')
        ->assertSee('Keine Rolle gibt dieses Recht');
    $result = fn (): string => $component->instance()->resultLabel('audit.view');

    expect($result())->toBe('Erlaubt');
    $component->set('rightsData.audit__view', 'deny');
    expect($result())->toBe('Nicht erlaubt');
    $component->assertSee('Rolle: Empfang')->assertDontSee('Ausnahme: entzogen');

    // Speichern führt zur Übersicht; der gespeicherte Stand zeigt sich beim erneuten Öffnen.
    $component->call('saveRights')->assertRedirect();
    $component = editAs($this->admin, $this->target)->assertSee('Ausnahme: entzogen, überschreibt Rolle: Empfang');
    $result = fn (): string => $component->instance()->resultLabel('audit.view');
    $component->set('rightsData.audit__view', 'role');
    expect($result())->toBe('Erlaubt');

    $component->set('rightsData.users__view', 'allow');
    expect($component->instance()->resultLabel('users.view'))->toBe('Erlaubt');
    $component->call('saveRights')->assertRedirect();
    editAs($this->admin, $this->target)->assertSee('Ausnahme: erlaubt');
});

it('escapes role names', function () {
    $this->clerk->forceFill(['name' => '"><img src=x>'])->save();

    editAs($this->admin, $this->target)->assertDontSeeHtml('<img src=x>');
});
