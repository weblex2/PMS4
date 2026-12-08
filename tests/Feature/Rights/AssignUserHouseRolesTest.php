<?php

use App\Actions\Rights\AssignUserHouseRoles;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->house = House::factory()->create();
    $this->clerk = AccessRole::factory()->create();
    $this->locked = AccessRole::factory()->create();
    $manager = AccessRole::factory()->withPermissions(['users.view', 'users.roles.assign'])->create();
    DB::table('access_role_grants')->insert(['role_id' => $manager->id, 'target_role_id' => $this->clerk->id, 'kind' => 'assign']);

    $this->actor = User::factory()->withRoleIn($this->house, $manager)->create();
    $this->target = User::factory()->withRoleIn($this->house, $this->locked)->create();
});

function assignRoles(array $roleIds, ?User $target = null): array
{
    $target ??= test()->target;
    app(AssignUserHouseRoles::class)->handle(test()->actor, $target, test()->house->id, $roleIds);

    return app(EffectivePermissions::class)->roleIds($target, test()->house->id);
}

it('behält vorhandene Rollen, die der Akteur nicht vergeben darf', function () {
    expect(assignRoles([$this->clerk->id]))->toBe([$this->clerk->id, $this->locked->id])
        ->and(assignRoles([]))->toBe([$this->locked->id]);
});

it('verwirft die ganze Änderung bei einer nicht zuweisbaren Rolle', function () {
    $other = AccessRole::factory()->create();

    expect(fn () => assignRoles([$this->clerk->id, $other->id]))->toThrow(AuthorizationException::class)
        ->and(app(EffectivePermissions::class)->roleIds($this->target, $this->house->id))->toBe([$this->locked->id]);
});

it('lehnt die Zuweisung an sich selbst ab', function () {
    expect(fn () => assignRoles([], $this->actor))->toThrow(AuthorizationException::class);
});
