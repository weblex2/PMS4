<?php

use App\Actions\Inventory\DeleteUnitBlock;
use App\Actions\Inventory\ListUnitBlocks;
use App\Actions\Inventory\SaveUnitBlock;
use App\Filament\Resources\UnitBlocks\Pages\CreateUnitBlock;
use App\Filament\Resources\UnitBlocks\Pages\ListUnitBlocks as ListUnitBlocksPage;
use App\Filament\Resources\UnitBlocks\UnitBlockResource;
use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\Inventory\DeleteUnitBlock as DeleteUnitBlockTool;
use App\Mcp\Tools\Inventory\ListUnitBlocks as ListUnitBlocksTool;
use App\Mcp\Tools\Inventory\SaveUnitBlock as SaveUnitBlockTool;
use App\Models\AccessRole;
use App\Models\House\Room;
use App\Models\House\RoomType;
use App\Models\House\Unit;
use App\Models\House\UnitBlock;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();
    $this->manager = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->nobody = User::factory()->withRoleIn($this->house, AccessRole::factory()->create())->create();
    $this->actingAs($this->actor);
    $type = RoomType::create(['code' => 'DZ', 'name_de' => 'DZ', 'name_en' => 'DZ', 'max_occupancy' => 2]);
    $unit = function (string $number) use ($type) {
        $room = Room::create(['number' => $number, 'room_type_id' => $type->id]);

        return Unit::create(['room_id' => $room->id, 'kind' => 'room', 'label' => $number]);
    };
    $this->unit = $unit('101');
    $this->other = $unit('102');
    $this->data = fn (array $over = []) => $over + [
        'unit_id' => $this->unit->id, 'kind' => 'defective',
        'starts_on' => '2027-03-10', 'ends_on' => '2027-03-12', 'reason' => 'Wasserschaden',
    ];
    $this->save = fn (array $data, ?int $id = null, ?User $as = null) => app(SaveUnitBlock::class)
        ->handle($as ?? $this->actor, $this->house->id, $data, $id);
});

function blockErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

it('blocks the nights from start up to but without the end date', function () {
    ($this->save)(($this->data)());
    $hits = fn (string $from, string $to) => UnitBlock::query()->overlapping("2027-03-$from", "2027-03-$to")->count();

    expect([$hits('10', '11'), $hits('11', '12'), $hits('12', '13'), $hits('09', '10')])->toBe([1, 1, 0, 0]);
});

it('validates dates, kind and reason', function () {
    $errors = fn (array $over) => blockErrors(fn () => ($this->save)(($this->data)($over)));

    expect($errors(['ends_on' => '2027-03-10']))->toBe(['ends_on'])
        ->and($errors(['ends_on' => '2027-03-09']))->toBe(['ends_on'])
        ->and($errors(['starts_on' => null, 'ends_on' => null]))->toBe(['starts_on', 'ends_on'])
        ->and($errors(['reason' => ' ']))->toBe(['reason'])
        ->and($errors(['reason' => str_repeat('x', 501)]))->toBe(['reason'])
        ->and($errors(['kind' => 'cleaning']))->toBe(['kind'])
        ->and($errors(['unit_id' => 999]))->toBe(['unit_id']);
});

it('rejects overlaps per unit but allows adjacent blocks and changing itself', function () {
    $block = ($this->save)(($this->data)());

    expect(blockErrors(fn () => ($this->save)(($this->data)(['starts_on' => '2027-03-11', 'ends_on' => '2027-03-14']))))->toBe(['starts_on']);

    $next = ($this->save)(($this->data)(['starts_on' => '2027-03-12', 'ends_on' => '2027-03-14']));
    ($this->save)(($this->data)(['unit_id' => $this->other->id]));
    ($this->save)(['ends_on' => '2027-03-11'], $block->id);

    expect(blockErrors(fn () => ($this->save)(['starts_on' => '2027-03-10'], $next->id)))->toBe(['starts_on'])
        ->and(blockErrors(fn () => ($this->save)(['unit_id' => $this->other->id], $block->id)))->toBe(['starts_on']);
});

it('changes only the sent fields and checks dates against the stored ones', function () {
    $block = ($this->save)(($this->data)());
    $changed = ($this->save)(['reason' => 'Neu'], $block->id)->fresh();

    expect([$changed->unit_id, $changed->kind, $changed->starts_on->toDateString(), $changed->ends_on->toDateString(), $changed->reason])
        ->toBe([$this->unit->id, 'defective', '2027-03-10', '2027-03-12', 'Neu'])
        ->and(blockErrors(fn () => ($this->save)(['ends_on' => '2027-03-10'], $block->id)))->toBe(['ends_on'])
        ->and(blockErrors(fn () => ($this->save)(['starts_on' => '2027-03-12'], $block->id)))->toBe(['ends_on']);
});

it('writes with the block right only and reads with block or view right', function () {
    $block = ($this->save)(($this->data)());
    $viewer = User::factory()->withRoleIn($this->house, AccessRole::factory()->create())->create();
    $delete = fn (User $as) => app(DeleteUnitBlock::class)->handle($as, $this->house->id, $block->id);

    expect(fn () => ($this->save)(['reason' => 'x'], $block->id, $this->manager))->toThrow(AuthorizationException::class)
        ->and(fn () => $delete($this->manager))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ListUnitBlocks::class)->query($viewer, $this->house->id))->toThrow(AuthorizationException::class)
        ->and(app(ListUnitBlocks::class)->query($this->manager, $this->house->id)->count())->toBe(1);
});

it('records an audit entry when a block is lifted', function () {
    $block = ($this->save)(($this->data)());

    app(DeleteUnitBlock::class)->handle($this->actor, $this->house->id, $block->id);

    expect(UnitBlock::query()->count())->toBe(0)
        ->and(DB::connection('house')->table('audits')->where('event', 'deleted')
            ->where('auditable_id', $block->id)->where('auditable_type', $block->getMorphClass())->count())->toBe(1);
});

it('creates and lifts a block in the interface', function () {
    Livewire::test(CreateUnitBlock::class)
        ->fillForm(($this->data)())
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(UnitBlockResource::getUrl('index'));

    Livewire::test(CreateUnitBlock::class)->fillForm(($this->data)())->call('create')->assertHasFormErrors(['starts_on']);

    $block = UnitBlock::query()->sole();
    Livewire::test(ListUnitBlocksPage::class)
        ->assertCanSeeTableRecords([$block])
        ->callAction(TestAction::make('delete')->table($block));

    expect(UnitBlock::query()->count())->toBe(0);
});

it('shows the interface read-only without the block right', function () {
    $block = ($this->save)(($this->data)());
    $can = fn () => [UnitBlockResource::canViewAny(), UnitBlockResource::canCreate(), UnitBlockResource::canEdit($block), UnitBlockResource::canDelete($block)];

    expect($can())->toBe([true, true, true, true]);
    $this->actingAs($this->manager);
    expect($can())->toBe([true, false, false, false]);
    $this->actingAs($this->nobody);
    expect($can())->toBe([false, false, false, false]);
});

function blockApi(User $user, string $method, string $path, array $data = [])
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($user->createToken('t')->plainTextToken)
        ->json($method, apiUrl($path), $data, ['X-House-Id' => (string) test()->house->id]);
}

function blockTool(User $user, string $tool, array $arguments = [])
{
    return PmsServer::actingAs($user)->tool($tool, ['house_id' => test()->house->id] + $arguments);
}

it('serves blocks over REST with the same rights', function () {
    blockApi($this->manager, 'POST', 'unit-blocks', ($this->data)())->assertForbidden();
    $id = blockApi($this->actor, 'POST', 'unit-blocks', ($this->data)())->assertCreated()
        ->assertJsonPath('data.ends_on', '2027-03-12')->json('data.id');
    blockApi($this->actor, 'POST', 'unit-blocks', ($this->data)())->assertUnprocessable();

    blockApi($this->manager, 'GET', 'unit-blocks')->assertOk()->assertJsonPath('data.0.id', $id);
    blockApi($this->nobody, 'GET', 'unit-blocks')->assertForbidden();

    blockApi($this->manager, 'PATCH', "unit-blocks/$id", ['reason' => 'x'])->assertForbidden();
    blockApi($this->actor, 'PATCH', "unit-blocks/$id", ['reason' => 'x'])->assertOk()
        ->assertJsonPath('data.unit_id', $this->unit->id)->assertJsonPath('data.kind', 'defective')
        ->assertJsonPath('data.starts_on', '2027-03-10')->assertJsonPath('data.ends_on', '2027-03-12');
    blockApi($this->actor, 'PATCH', "unit-blocks/$id", ['ends_on' => '2027-03-10'])->assertUnprocessable();

    blockApi($this->manager, 'DELETE', "unit-blocks/$id")->assertForbidden();
    blockApi($this->actor, 'DELETE', "unit-blocks/$id")->assertNoContent();
    blockApi($this->actor, 'DELETE', "unit-blocks/$id")->assertNotFound();
});

it('serves blocks over MCP with the same rights', function () {
    blockTool($this->manager, SaveUnitBlockTool::class, ($this->data)())->assertHasErrors();
    blockTool($this->actor, SaveUnitBlockTool::class, ($this->data)())->assertOk();
    $id = UnitBlock::query()->sole()->id;

    blockTool($this->manager, ListUnitBlocksTool::class)->assertOk()->assertSee('Wasserschaden');
    blockTool($this->nobody, ListUnitBlocksTool::class)->assertHasErrors();

    blockTool($this->actor, SaveUnitBlockTool::class, ['id' => $id, 'reason' => 'Neu'])->assertOk()->assertSee('2027-03-12');

    blockTool($this->manager, DeleteUnitBlockTool::class, ['id' => $id])->assertHasErrors();
    blockTool($this->actor, DeleteUnitBlockTool::class, ['id' => $id])->assertOk();
    expect(UnitBlock::query()->count())->toBe(0);
});

it('tells MCP clients that the end date is exclusive', function (string $tool) {
    expect((new $tool)->description())->toContain('ends_on is exclusive');
})->with([ListUnitBlocksTool::class, SaveUnitBlockTool::class]);
