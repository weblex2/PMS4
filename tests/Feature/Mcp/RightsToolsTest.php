<?php

use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\Rights\GetUserRights;
use App\Mcp\Tools\Rights\ListHouseUsers;
use App\Mcp\Tools\Rights\ListRoles;
use App\Mcp\Tools\Rights\SetUserRight;
use App\Mcp\Tools\Rights\SetUserRoles;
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

function rightsTool(User $actor, string $tool, array $arguments = [])
{
    return PmsServer::actingAs($actor)->tool($tool, $arguments + ['house_id' => test()->house->id]);
}

function toolRoles(User $user): array
{
    return app(EffectivePermissions::class)->roleIds($user, test()->house->id);
}

function toolExceptions(User $user): array
{
    return DB::table('user_house_permissions')->where('user_id', $user->id)->pluck('effect', 'permission')->all();
}

/** @return array<string, array<string, mixed>> Tool zu gültigen Argumenten ohne house_id */
function rightsCalls(User $target): array
{
    return [
        ListHouseUsers::class => [],
        GetUserRights::class => ['user_id' => $target->id],
        SetUserRoles::class => ['user_id' => $target->id, 'role_ids' => []],
        SetUserRight::class => ['user_id' => $target->id, 'permission' => 'audit.view', 'effect' => 'allow'],
        ListRoles::class => [],
    ];
}

it('liest Benutzer, Rechte und Rollen des Hauses', function () {
    $admin = User::factory()->admin()->create();
    $admin->houses()->attach($this->house);

    rightsTool($this->actor, ListHouseUsers::class)->assertOk()
        ->assertSee($this->target->email)->assertDontSee($admin->email);
    rightsTool($this->actor, GetUserRights::class, ['user_id' => $this->target->id])->assertOk()
        ->assertSee(['assignable_role_ids', 'rights_blocker']);
    rightsTool($this->actor, ListRoles::class, ['user_id' => $this->target->id])->assertOk()
        ->assertSee([$this->clerk->name, 'assignable']);
});

it('verweigert alle Tools ohne users.view (01.1 D-07)', function () {
    $blind = User::factory()->withRoleIn($this->house, $this->blind)->create();

    foreach (rightsCalls($this->target) as $tool => $arguments) {
        rightsTool($blind, $tool, $arguments)->assertHasErrors(['This action is unauthorized.']);
    }

    expect(toolRoles($this->target))->toBe([$this->clerk->id])->and(toolExceptions($this->target))->toBe([]);
});

it('meldet fremde, inaktive, unbekannte und fehlende Häuser gleich', function (string $case) {
    $houseId = match ($case) {
        'fremd' => House::factory()->create()->id,
        'inaktiv' => tap($this->house)->update(['is_active' => false])->id,
        'unbekannt' => 999999,
        'fehlt' => null,
    };

    foreach (rightsCalls($this->target) as $tool => $arguments) {
        rightsTool($this->actor, $tool, ['house_id' => $houseId] + $arguments)
            ->assertHasErrors(['This action is unauthorized.']);
    }

    expect(toolRoles($this->target))->toBe([$this->clerk->id])->and(toolExceptions($this->target))->toBe([]);
})->with(['fremd', 'inaktiv', 'unbekannt', 'fehlt']);

it('behält nicht zuweisbare vorhandene Rollen, auch bei leerer Liste', function () {
    $this->target->rolesInHouse($this->house->id)->attach($this->locked->id);

    rightsTool($this->actor, SetUserRoles::class, ['user_id' => $this->target->id, 'role_ids' => []])->assertOk();
    expect(toolRoles($this->target))->toBe([$this->locked->id]);
});

it('ändert bei einer nicht zuweisbaren Rolle nichts', function () {
    rightsTool($this->actor, SetUserRoles::class, ['user_id' => $this->target->id, 'role_ids' => [$this->locked->id]])
        ->assertHasErrors(['This action is unauthorized.']);

    expect(toolRoles($this->target))->toBe([$this->clerk->id]);
});

it('setzt und löscht eine persönliche Ausnahme', function () {
    $arguments = ['user_id' => $this->target->id, 'permission' => 'audit.view'];

    foreach (['allow', 'deny', null] as $effect) {
        rightsTool($this->actor, SetUserRight::class, $arguments + ['effect' => $effect])->assertOk();
        expect(toolExceptions($this->target))->toBe($effect === null ? [] : ['audit.view' => $effect]);
    }
});

it('weist falsche Eingaben ab', function (string $tool, array $arguments) {
    rightsTool($this->actor, $tool, ['user_id' => $this->target->id] + $arguments)->assertHasErrors();

    expect(toolRoles($this->target))->toBe([$this->clerk->id])->and(toolExceptions($this->target))->toBe([]);
})->with([
    'Rollen fehlen' => [SetUserRoles::class, []],
    'Rollen als Text' => [SetUserRoles::class, ['role_ids' => ['1abc']]],
    'Recht unbekannt' => [SetUserRight::class, ['permission' => 'gibt.es.nicht', 'effect' => 'allow']],
    'Effekt unbekannt' => [SetUserRight::class, ['permission' => 'audit.view', 'effect' => 'vielleicht']],
    'Effekt fehlt' => [SetUserRight::class, ['permission' => 'audit.view']],
]);

it('verweigert Selbst, Admin-Ziel und reine Leser (D-25)', function (string $case) {
    $admin = User::factory()->admin()->create();
    $admin->houses()->attach($this->house);
    [$actor, $target] = match ($case) {
        'selbst' => [$this->actor, $this->actor],
        'Admin-Ziel' => [$this->actor, $admin],
        'nur users.view' => [User::factory()->withRoleIn($this->house, $this->viewer)->create(), $this->target],
    };
    $before = toolRoles($target);

    rightsTool($actor, SetUserRoles::class, ['user_id' => $target->id, 'role_ids' => [$this->clerk->id]])
        ->assertHasErrors(['This action is unauthorized.']);
    rightsTool($actor, SetUserRight::class, ['user_id' => $target->id, 'permission' => 'audit.view', 'effect' => 'allow'])
        ->assertHasErrors(['This action is unauthorized.']);

    expect(toolRoles($target))->toBe($before)->and(toolExceptions($target))->toBe([]);
})->with(['selbst', 'Admin-Ziel', 'nur users.view']);

it('schreibt das Haus in den Zugriffslog', function () {
    $token = $this->actor->createToken('t')->plainTextToken;

    mcpCall($token, 'tools/call', ['name' => 'list-roles', 'arguments' => ['house_id' => $this->house->id]])->assertOk();

    expect(Audit::query()->where('event', 'mcp_access')->latest('id')->first()->new_values['house_id'])
        ->toBe($this->house->id);
});
