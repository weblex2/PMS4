<?php

use App\Actions\MasterData\DeleteTaxRateValue;
use App\Actions\MasterData\SaveTaxRate;
use App\Actions\MasterData\SetTaxRateValue;
use App\Filament\Resources\TaxRates\Pages\CreateTaxRate;
use App\Filament\Resources\TaxRates\Pages\EditTaxRate;
use App\Filament\Resources\TaxRates\RelationManagers\ValuesRelationManager;
use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\MasterData\DeleteTaxRateValue as DeleteTool;
use App\Mcp\Tools\MasterData\ListTaxRates as ListTool;
use App\Mcp\Tools\MasterData\SaveTaxRate as SaveTool;
use App\Mcp\Tools\MasterData\SetTaxRateValue as SetTool;
use App\Models\AccessRole;
use App\Models\House\TaxRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    // 23:30 UTC ist in Berlin schon der 11.03.
    $this->travelTo(CarbonImmutable::parse('2027-03-10 23:30:00', 'UTC'));
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();
    $this->actingAs($this->actor);

    $this->save = fn (array $data, ?int $id = null) => app(SaveTaxRate::class)->handle($this->actor, $this->house->id, $data, $id);
    $this->set = fn (int $id, string $from, mixed $rate) => app(SetTaxRateValue::class)
        ->handle($this->actor, $this->house->id, $id, ['valid_from' => $from, 'rate' => $rate]);
    $this->delete = fn (int $id, int $valueId) => app(DeleteTaxRateValue::class)->handle($this->actor, $this->house->id, $id, $valueId);
    $this->make = fn (string $from = '2027-01-01', mixed $rate = 7) => ($this->save)(['name' => 'Test', 'valid_from' => $from, 'rate' => $rate]);
    $this->valueId = fn (TaxRate $tax, string $from) => $tax->values()->whereDate('valid_from', $from)->value('id');
    $this->on = fn (TaxRate $tax, string $date) => $tax->rateOn(CarbonImmutable::parse($date));
});

function taxErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

function taxApi(User $user, string $method, string $path, array $data = [])
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($user->createToken('t')->plainTextToken)
        ->json($method, apiUrl($path), $data, ['X-House-Id' => (string) test()->house->id]);
}

it('requires a name and a first value with at most two decimals between 0 and 100', function () {
    expect(taxErrors(fn () => ($this->save)([])))->toBe(['name', 'valid_from', 'rate']);

    foreach ([-1, 100.01, '7.125', 'x'] as $rate) {
        expect(taxErrors(fn () => ($this->make)('2027-01-01', $rate)))->toBe(['rate']);
    }

    $tax = ($this->make)('2027-01-01', '7.5');

    expect(($this->on)($tax, '2027-01-01'))->toBe('7.50')
        ->and(taxErrors(fn () => ($this->make)()))->toBe(['name'])
        ->and(DB::connection('house')->table('audits')->where('auditable_type', 'like', '%TaxRateValue')->count())->toBe(1);
});

it('determines the rate valid on a date, also for late additions in the past', function () {
    $tax = ($this->make)();
    ($this->set)($tax->id, '2027-05-01', 19);

    expect(($this->on)($tax, '2026-12-31'))->toBeNull()
        ->and(($this->on)($tax, '2027-04-30'))->toBe('7.00')
        ->and(($this->on)($tax, '2027-05-01'))->toBe('19.00');

    ($this->set)($tax->id, '2027-02-01', 16);

    expect(($this->on)($tax, '2027-02-01'))->toBe('16.00');
});

it('replaces only future values', function () {
    $tax = ($this->make)();
    ($this->set)($tax->id, '2027-03-11', 8);
    ($this->set)($tax->id, '2027-03-12', 9);
    ($this->set)($tax->id, '2027-03-12', 10);

    expect(($this->on)($tax, '2027-03-12'))->toBe('10.00')
        ->and(taxErrors(fn () => ($this->set)($tax->id, '2027-01-01', 19)))->toBe(['rate'])
        ->and(taxErrors(fn () => ($this->set)($tax->id, '2027-03-11', 19)))->toBe(['rate'])
        // derselbe Satz noch einmal ändert nichts
        ->and(taxErrors(fn () => ($this->set)($tax->id, '2027-03-11', '8.00')))->toBe([])
        ->and($tax->values()->count())->toBe(3);
});

it('deletes only future values and never the only one', function () {
    $tax = ($this->make)();
    ($this->set)($tax->id, '2027-03-11', 8);
    ($this->set)($tax->id, '2027-03-12', 9);

    foreach (['2027-01-01', '2027-03-11'] as $from) {
        expect(taxErrors(fn () => ($this->delete)($tax->id, ($this->valueId)($tax, $from))))->toBe(['value']);
    }

    ($this->delete)($tax->id, ($this->valueId)($tax, '2027-03-12'));
    $future = ($this->save)(['name' => 'Neu', 'valid_from' => '2028-01-01', 'rate' => 5]);

    expect($tax->values()->count())->toBe(2)
        ->and(taxErrors(fn () => ($this->delete)($future->id, ($this->valueId)($future, '2028-01-01'))))->toBe(['value']);
});

it('keeps is_active and the values when only the name changes', function () {
    $tax = ($this->save)(['name' => 'Alt', 'valid_from' => '2027-01-01', 'rate' => 7, 'is_active' => false]);

    taxApi($this->actor, 'PATCH', "tax-rates/{$tax->id}", ['name' => 'Neu'])->assertOk()
        ->assertJsonPath('data.is_active', false)->assertJsonPath('data.values.0.rate', '7.00');

    expect(taxErrors(fn () => ($this->save)(['rate' => 19], $tax->id)))->toBe(['rate']);
});

it('guards every REST route', function () {
    $nobody = User::factory()->withRoleIn($this->house, AccessRole::factory()->create())->create();
    $data = ['name' => 'Test', 'valid_from' => '2027-01-01', 'rate' => 7];
    $value = ['valid_from' => '2027-06-01', 'rate' => 19];

    taxApi($this->viewer, 'POST', 'tax-rates', $data)->assertForbidden();
    $id = taxApi($this->actor, 'POST', 'tax-rates', $data)->assertCreated()->json('data.id');
    taxApi($this->viewer, 'GET', 'tax-rates')->assertOk()->assertJsonPath('meta.total', TaxRate::count());
    taxApi($nobody, 'GET', 'tax-rates')->assertForbidden();
    taxApi($this->viewer, 'PATCH', "tax-rates/{$id}", ['name' => 'X'])->assertForbidden();
    taxApi($this->viewer, 'PUT', "tax-rates/{$id}/values", $value)->assertForbidden();
    $valueId = taxApi($this->actor, 'PUT', "tax-rates/{$id}/values", $value)->assertOk()->json('data.values.1.id');
    taxApi($this->viewer, 'DELETE', "tax-rates/{$id}/values/{$valueId}")->assertForbidden();
    taxApi($this->actor, 'DELETE', "tax-rates/{$id}/values/{$valueId}")->assertNoContent();
});

it('does not delete a value through another tax rate', function () {
    $tax = ($this->make)();
    $other = ($this->save)(['name' => 'Andere', 'valid_from' => '2028-01-01', 'rate' => 5]);

    taxApi($this->actor, 'DELETE', "tax-rates/{$tax->id}/values/".($this->valueId)($other, '2028-01-01'))->assertNotFound();
});

it('guards every MCP tool', function () {
    $as = fn (User $user, string $tool, array $args = []) => PmsServer::actingAs($user)
        ->tool($tool, ['house_id' => $this->house->id, ...$args]);
    $tax = ($this->make)();
    $value = ['id' => $tax->id, 'valid_from' => '2027-06-01', 'rate' => 19];

    $as($this->viewer, ListTool::class)->assertOk()->assertSee('Test');
    $as(User::factory()->create(), ListTool::class)->assertHasErrors();
    $as($this->viewer, SaveTool::class, ['id' => $tax->id, 'name' => 'X'])->assertHasErrors();
    $as($this->actor, SaveTool::class, ['id' => $tax->id, 'name' => 'Umbenannt'])->assertOk();
    $as($this->viewer, SetTool::class, $value)->assertHasErrors();
    $as($this->actor, SetTool::class, $value)->assertOk();
    $args = ['id' => $tax->id, 'value_id' => ($this->valueId)($tax, '2027-06-01')];
    $as($this->viewer, DeleteTool::class, $args)->assertHasErrors();
    $as($this->actor, DeleteTool::class, $args)->assertOk();

    expect($tax->values()->count())->toBe(1);
});

it('refuses writing actions without the manage right', function () {
    $this->actor = $this->viewer;

    ($this->make)();
})->throws(AuthorizationException::class);

it('creates and maintains values in the panel through the actions', function () {
    Livewire::test(CreateTaxRate::class)
        ->fillForm(['name' => 'Panel', 'valid_from' => '2027-01-01', 'rate' => '7'])
        ->call('create')->assertHasNoFormErrors();
    $tax = TaxRate::where('name', 'Panel')->firstOrFail();

    $manager = Livewire::test(ValuesRelationManager::class, ['ownerRecord' => $tax, 'pageClass' => EditTaxRate::class])
        ->callTableAction('setValue', data: ['valid_from' => '2027-01-01', 'rate' => '19'])
        ->assertHasTableActionErrors(['rate'])
        ->unmountTableAction()
        ->callTableAction('setValue', data: ['valid_from' => '2027-06-01', 'rate' => '19'])
        ->assertHasNoTableActionErrors();

    $manager->assertTableActionHidden('deleteValue', $tax->values()->whereDate('valid_from', '2027-01-01')->first())
        ->callTableAction('deleteValue', $tax->values()->whereDate('valid_from', '2027-06-01')->first());

    expect($tax->values()->count())->toBe(1);
});
