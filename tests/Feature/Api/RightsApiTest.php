<?php

use App\Models\AccessRole;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->house = House::factory()->create();
    app(HouseDatabase::class)->create($this->house);

    $this->clerk = AccessRole::factory()->create();
    $this->locked = AccessRole::factory()->create();
    $this->viewer = AccessRole::factory()->withPermissions(['users.view'])->create();
    $this->blind = AccessRole::factory()->withPermissions(['users.roles.assign', 'users.rights.manage'])->create();
    $this->manager = AccessRole::factory()
        ->withPermissions(['users.view', 'users.roles.assign', 'users.rights.manage'])->create();
    foreach ([$this->manager, $this->blind] as $role) {
        foreach (['assign', 'rights'] as $kind) {
            DB::table('access_role_grants')->insert(['role_id' => $role->id, 'target_role_id' => $this->clerk->id, 'kind' => $kind]);
        }
    }

    $this->actor = User::factory()->withRoleIn($this->house, $this->manager)->create();
    $this->target = User::factory()->withRoleIn($this->house, $this->clerk)->create();
});

function rightsPut(User $actor, string $path, array $data)
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($actor->createToken('t')->plainTextToken)
        ->putJson(apiUrl($path), $data, ['X-House-Id' => (string) test()->house->id]);
}

function houseRoles(User $user): array
{
    return app(EffectivePermissions::class)->roleIds($user, test()->house->id);
}

function exceptionsOf(User $user): array
{
    return DB::table('user_house_permissions')->where('user_id', $user->id)->pluck('effect', 'permission')->all();
}

it('setzt zuweisbare Rollen und entfernt sie mit leerer Liste', function () {
    $path = "house-users/{$this->target->id}/roles";

    rightsPut($this->actor, $path, ['role_ids' => []])->assertOk()->assertJsonPath('data.role_ids', []);
    expect(houseRoles($this->target))->toBe([]);

    rightsPut($this->actor, $path, ['role_ids' => [$this->clerk->id]])->assertOk()
        ->assertJsonPath('data.role_ids', [$this->clerk->id]);
});

it('ändert bei einer nicht zuweisbaren Rolle nichts', function () {
    rightsPut($this->actor, "house-users/{$this->target->id}/roles", ['role_ids' => [$this->locked->id]])
        ->assertForbidden();

    expect(houseRoles($this->target))->toBe([$this->clerk->id]);
});

it('behält nicht zuweisbare vorhandene Rollen', function () {
    $this->target->rolesInHouse($this->house->id)->attach($this->locked->id);
    $path = "house-users/{$this->target->id}/roles";

    rightsPut($this->actor, $path, ['role_ids' => [$this->clerk->id]])->assertOk()
        ->assertJsonPath('data.role_ids', [$this->clerk->id, $this->locked->id]);
    rightsPut($this->actor, $path, ['role_ids' => []])->assertOk()
        ->assertJsonPath('data.role_ids', [$this->locked->id]);
});

it('meldet eine falsche Eingabe für Rollen mit 422', function (array $data) {
    rightsPut($this->actor, "house-users/{$this->target->id}/roles", $data)->assertStatus(422);

    expect(houseRoles($this->target))->toBe([$this->clerk->id]);
})->with([
    'fehlt' => [[]],
    'null' => [['role_ids' => null]],
    'Text' => [['role_ids' => 'abc']],
    'Text in der Liste' => [['role_ids' => ['1abc']]],
    'Wahrheitswert' => [['role_ids' => [true]]],
]);

it('setzt und löscht eine persönliche Ausnahme', function () {
    $path = "house-users/{$this->target->id}/rights/audit.view";

    rightsPut($this->actor, $path, ['effect' => 'allow'])->assertOk()
        ->assertJsonPath('data.permissions', fn (array $rights) => $rights['audit.view']['effect'] === 'allow');
    expect(exceptionsOf($this->target))->toBe(['audit.view' => 'allow']);

    rightsPut($this->actor, $path, ['effect' => 'deny'])->assertOk();
    expect(exceptionsOf($this->target))->toBe(['audit.view' => 'deny']);

    rightsPut($this->actor, $path, ['effect' => null])->assertOk();
    expect(exceptionsOf($this->target))->toBe([]);
});

it('meldet unbekannte Rechte und Effekte mit 422', function (string $permission, array $data) {
    rightsPut($this->actor, "house-users/{$this->target->id}/rights/{$permission}", $data)->assertStatus(422);

    expect(exceptionsOf($this->target))->toBe([]);
})->with([
    'Recht unbekannt' => ['gibt.es.nicht', ['effect' => 'allow']],
    'Effekt unbekannt' => ['audit.view', ['effect' => 'vielleicht']],
    'Effekt fehlt' => ['audit.view', []],
]);

it('verweigert Selbst, Admin-Ziel und Akteure ohne users.view (D-25)', function (string $case) {
    $admin = User::factory()->admin()->create();
    $admin->houses()->attach($this->house);
    [$actor, $target] = match ($case) {
        'selbst' => [$this->actor, $this->actor],
        'Admin-Ziel' => [$this->actor, $admin],
        'Admin-Ziel als Admin' => [User::factory()->admin()->create(), $admin],
        'ohne users.view' => [User::factory()->withRoleIn($this->house, $this->blind)->create(), $this->target],
        'nur users.view' => [User::factory()->withRoleIn($this->house, $this->viewer)->create(), $this->target],
    };
    $before = houseRoles($target);

    rightsPut($actor, "house-users/{$target->id}/roles", ['role_ids' => [$this->clerk->id]])->assertForbidden();
    rightsPut($actor, "house-users/{$target->id}/rights/audit.view", ['effect' => 'allow'])->assertForbidden();

    expect(houseRoles($target))->toBe($before)->and(exceptionsOf($target))->toBe([]);
})->with(['selbst', 'Admin-Ziel', 'Admin-Ziel als Admin', 'ohne users.view', 'nur users.view']);

it('schreibt Änderungen mit dem Token-Benutzer ins Audit', function () {
    // Ausnahme zuerst: ein Ziel ohne Rollen darf ein Nicht-Admin nicht mehr bearbeiten.
    rightsPut($this->actor, "house-users/{$this->target->id}/rights/audit.view", ['effect' => 'deny'])->assertOk();
    rightsPut($this->actor, "house-users/{$this->target->id}/roles", ['role_ids' => []])->assertOk();

    $audits = Audit::query()->whereIn('event', ['role_removed', 'right_set'])->get();

    expect($audits)->toHaveCount(2)
        ->and($audits->pluck('user_id')->unique()->all())->toBe([$this->actor->id]);
});
