<?php

use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use App\Support\Rights\PermissionCatalog;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['pms.auto_provision' => false]);

    $this->house = House::factory()->create();
    $this->other = House::factory()->create();
    // Hausgebundene Routen verbinden die Haus-Datenbank.
    app(HouseDatabase::class)->create($this->house);
    $this->clerk = AccessRole::factory()->withPermissions(['audit.view'])->create();
    $this->foreign = AccessRole::factory()->create();
    $this->viewer = AccessRole::factory()->withPermissions(['users.view'])->create();
    $this->manager = AccessRole::factory()
        ->withPermissions(['users.view', 'users.roles.assign', 'users.rights.manage'])->create();
    foreach (['assign', 'rights'] as $kind) {
        DB::table('access_role_grants')->insert(['role_id' => $this->manager->id, 'target_role_id' => $this->clerk->id, 'kind' => $kind]);
    }

    $this->admin = User::factory()->admin()->create();
    $this->admin->houses()->sync([$this->house->id]);
    $this->actor = User::factory()->withRoleIn($this->house, $this->manager)->create();
    $this->reader = User::factory()->withRoleIn($this->house, $this->viewer)->create();
    $this->plain = User::factory()->withRoleIn($this->house, $this->foreign)->create();
    $this->target = User::factory()->withRoleIn($this->house, $this->clerk)->create();
    $this->outsider = User::factory()->withRoleIn($this->other, $this->clerk)->create();
});

function rightsGet(User $actor, House $house, string $path)
{
    return apiGet($actor->createToken('t')->plainTextToken, $path, ['X-House-Id' => (string) $house->id]);
}

it('erlaubt das Lesen mit users.view oder als Admin, sonst nicht', function (string $path) {
    $path = str_replace('{target}', (string) $this->target->id, $path);

    rightsGet($this->reader, $this->house, $path)->assertOk();
    rightsGet($this->admin, $this->house, $path)->assertOk();
    rightsGet($this->plain, $this->house, $path)->assertForbidden();
    rightsGet($this->reader, $this->other, $path)->assertForbidden();
})->with(['house-users', 'house-users/{target}/rights', 'roles']);

it('zeigt nur Benutzer des Hauses und Nicht-Admins keine Admins', function () {
    $ids = rightsGet($this->reader, $this->house, 'house-users')->assertOk()
        ->assertJsonMissingPath('data.0.house_ids')
        ->json('data.*.id');
    expect($ids)->toContain($this->target->id)->not->toContain($this->admin->id)->not->toContain($this->outsider->id);

    expect(rightsGet($this->admin, $this->house, 'house-users')->json('data.*.id'))->toContain($this->admin->id);
});

it('verweigert Ziele ausserhalb des Hauses und verborgene Admins gleich', function (string $who) {
    $id = match ($who) {
        'outsider' => $this->outsider->id,
        'admin' => $this->admin->id,
        'unknown' => 999999,
    };

    rightsGet($this->reader, $this->house, "house-users/{$id}/rights")->assertForbidden();
    rightsGet($this->reader, $this->house, "roles?user_id={$id}")->assertForbidden();
})->with(['outsider', 'admin', 'unknown']);

it('liefert Rollen, Herkunft je Recht und die Delegationsgrenzen', function () {
    $data = rightsGet($this->actor, $this->house, "house-users/{$this->target->id}/rights")->assertOk()->json('data');

    expect($data['user_id'])->toBe($this->target->id)
        ->and($data['role_ids'])->toBe([$this->clerk->id])
        ->and(array_keys($data['permissions']))->toBe(PermissionCatalog::keys())
        ->and($data['permissions']['audit.view'])->toBe(['effect' => null, 'roles' => [$this->clerk->name], 'allowed' => true])
        ->and($data['assignable_role_ids'])->toBe([$this->clerk->id])
        ->and($data['rights_blocker'])->toBeNull();

    rightsGet($this->reader, $this->house, "house-users/{$this->target->id}/rights")
        ->assertJsonPath('data.assignable_role_ids', [])
        ->assertJsonPath('data.rights_blocker', 'no_permission');
});

it('listet die Rollen mit Rechten, mit user_id auch die Zuweisbarkeit', function () {
    $roles = collect(rightsGet($this->actor, $this->house, 'roles')->assertOk()->json('data'))->keyBy('id');
    expect($roles)->toHaveCount(AccessRole::query()->count())
        ->and($roles[$this->clerk->id])->toBe(['id' => $this->clerk->id, 'name' => $this->clerk->name, 'permissions' => ['audit.view']]);

    $roles = collect(rightsGet($this->actor, $this->house, "roles?user_id={$this->target->id}")->assertOk()->json('data'))->keyBy('id');
    expect($roles[$this->clerk->id]['assignable'])->toBeTrue()
        ->and($roles[$this->foreign->id]['assignable'])->toBeFalse();

    rightsGet($this->actor, $this->house, 'roles?user_id=abc')->assertStatus(422);
});

it('bietet keine Endpunkte zum Ändern von Rollenvorlagen', function () {
    $methods = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/roles'))
        ->flatMap->methods()->unique()->values()->all();

    expect($methods)->toBe(['GET', 'HEAD']);
});
