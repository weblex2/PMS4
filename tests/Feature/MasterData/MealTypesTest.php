<?php

use App\Actions\MasterData\SaveMealType;
use App\Filament\Resources\MealTypes\Pages\CreateMealType;
use App\Filament\Resources\MealTypes\Pages\EditMealType;
use App\Filament\Resources\MealTypes\Pages\ListMealTypes;
use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\MasterData\ListMealTypes as ListTool;
use App\Mcp\Tools\MasterData\SaveMealType as SaveTool;
use App\Models\AccessRole;
use App\Models\Audit;
use App\Models\House\MealType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();
    $this->actingAs($this->actor);
    $this->save = fn (array $data, ?int $id = null) => app(SaveMealType::class)->handle($this->actor, $this->house->id, $data, $id);
    $this->meal = fn (string $code) => MealType::where('code', $code)->firstOrFail();
    $this->parts = fn (string $code) => ($this->meal)($code)->components()->orderBy('meal_types.id')->pluck('code')->all();
});

function mealErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

it('requires a unique code and both names', function () {
    expect(mealErrors(fn () => ($this->save)([])))->toBe(['code', 'name_de', 'name_en'])
        ->and(mealErrors(fn () => ($this->save)(['code' => 'BF', 'name_de' => 'x', 'name_en' => 'x'])))->toBe(['code'])
        ->and(mealErrors(fn () => ($this->save)(['code' => 'BF'], ($this->meal)('BF')->id)))->toBe([]);
});

it('changes components, audits it and keeps them when not sent', function () {
    $hb = ($this->meal)('HB');
    $ids = [($this->meal)('BF')->id, ($this->meal)('LP')->id];
    $audits = fn () => Audit::on('house')->where('auditable_type', $hb->getMorphClass())->where('auditable_id', $hb->id)->count();

    ($this->save)(['component_ids' => $ids], $hb->id);
    expect(($this->parts)('HB'))->toBe(['BF', 'LP'])->and($audits())->toBe(1);

    ($this->save)(['name_en' => 'Half'], $hb->id);
    ($this->save)(['component_ids' => array_reverse($ids)], $hb->id);
    expect(($this->parts)('HB'))->toBe(['BF', 'LP'])->and($audits())->toBe(2);

    ($this->save)(['component_ids' => []], $hb->id);
    expect(($this->parts)('HB'))->toBe([])->and($audits())->toBe(3);
});

it('rejects self reference, nesting and unknown components', function () {
    $id = fn (string $code) => ($this->meal)($code)->id;
    $set = fn (string $code, array $ids) => mealErrors(fn () => ($this->save)(['component_ids' => $ids], $id($code)));

    expect($set('LP', [$id('LP')]))->toBe(['component_ids'])
        // HB hat selbst Bausteine
        ->and($set('LP', [$id('HB')]))->toBe(['component_ids'])
        // BF ist schon Baustein
        ->and($set('BF', [$id('LP')]))->toBe(['component_ids'])
        ->and($set('LP', [999999]))->toBe(['component_ids.0'])
        ->and($set('BF', []))->toBe([])
        ->and(($this->parts)('LP'))->toBe([])
        ->and(($this->parts)('BF'))->toBe([]);

    // Abgelehnte Neuanlage hinterlässt nichts
    mealErrors(fn () => ($this->save)(['code' => 'XX', 'name_de' => 'x', 'name_en' => 'x', 'component_ids' => [$id('HB')]]));
    expect(MealType::where('code', 'XX')->exists())->toBeFalse();
});

it('creates and edits in the panel and returns to the list', function () {
    Livewire::test(CreateMealType::class)
        ->fillForm(['code' => 'SN', 'name_de' => 'Snack', 'name_en' => 'Snack', 'component_ids' => [($this->meal)('BF')->id]])
        ->call('create')->assertHasNoFormErrors()->assertRedirect(ListMealTypes::getUrl());

    $snack = ($this->meal)('SN');
    expect(($this->parts)('SN'))->toBe(['BF']);

    Livewire::test(EditMealType::class, ['record' => $snack->id])
        ->assertFormSet(['component_ids' => [($this->meal)('BF')->id]])
        ->fillForm(['component_ids' => [($this->meal)('DI')->id]])
        ->call('save')->assertHasNoFormErrors()->assertRedirect(ListMealTypes::getUrl());

    expect(($this->parts)('SN'))->toBe(['DI']);

    Livewire::test(ListMealTypes::class)->assertCanSeeTableRecords(MealType::all());
});

it('refuses saving without the manage right', function () {
    $this->actor = $this->viewer;

    ($this->save)(['code' => 'SN', 'name_de' => 'Snack', 'name_en' => 'Snack']);
})->throws(AuthorizationException::class);

function mealApi(User $user, string $method, string $path, array $data = [])
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($user->createToken('t')->plainTextToken)
        ->json($method, apiUrl($path), $data, ['X-House-Id' => (string) test()->house->id]);
}

it('keeps components and fields that a PATCH does not send', function () {
    $hb = ($this->meal)('HB');
    $parts = [($this->meal)('BF')->id, ($this->meal)('DI')->id];
    $expected = ['id' => $hb->id, 'code' => 'HB', 'name_de' => 'Halbpension', 'name_en' => 'Half', 'is_active' => true, 'component_ids' => $parts];

    mealApi($this->actor, 'PATCH', "meal-types/{$hb->id}", ['name_en' => 'Half'])->assertOk()->assertJsonPath('data', $expected);
    mealApi($this->actor, 'PATCH', "meal-types/{$hb->id}", ['component_ids' => []])->assertOk()
        ->assertJsonPath('data', [...$expected, 'component_ids' => []]);
});

it('guards every REST route', function () {
    $nobody = User::factory()->withRoleIn($this->house, AccessRole::factory()->create())->create();
    $data = ['code' => 'SN', 'name_de' => 'Snack', 'name_en' => 'Snack'];

    mealApi($this->viewer, 'POST', 'meal-types', $data)->assertForbidden();
    $id = mealApi($this->actor, 'POST', 'meal-types', $data)->assertCreated()->json('data.id');
    mealApi($this->viewer, 'GET', 'meal-types')->assertOk()->assertJsonPath('meta.total', 7);
    mealApi($nobody, 'GET', 'meal-types')->assertForbidden();
    mealApi($this->viewer, 'PATCH', "meal-types/{$id}", ['name_en' => 'x'])->assertForbidden();
});

it('guards every MCP tool and passes components', function () {
    $as = fn (User $user, string $tool, array $args = []) => PmsServer::actingAs($user)
        ->tool($tool, ['house_id' => $this->house->id, ...$args]);
    $data = ['code' => 'SN', 'name_de' => 'Snack', 'name_en' => 'Snack', 'component_ids' => [($this->meal)('BF')->id]];

    $as($this->viewer, ListTool::class)->assertOk()->assertSee('Halbpension');
    $as(User::factory()->create(), ListTool::class)->assertHasErrors();
    $as($this->viewer, SaveTool::class, $data)->assertHasErrors();
    $as($this->actor, SaveTool::class, $data)->assertOk();
    $as($this->actor, SaveTool::class, ['id' => ($this->meal)('SN')->id, 'name_en' => 'Bite'])->assertOk();

    expect(($this->parts)('SN'))->toBe(['BF']);
});
