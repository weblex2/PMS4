<?php

use App\Actions\MasterData\ListAmenities;
use App\Actions\MasterData\SaveAmenity;
use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\MasterData\ListAmenities as ListAmenitiesTool;
use App\Mcp\Tools\MasterData\SaveAmenity as SaveAmenityTool;
use App\Models\AccessRole;
use App\Models\House\Amenity;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->actingAs($this->actor);
    $this->save = fn (array $data, ?int $id = null) => app(SaveAmenity::class)->handle($this->actor, $this->house->id, $data, $id);
});

function amenityErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

it('creates an active amenity with an audit entry in the house database', function () {
    $amenity = ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);

    expect($amenity->is_active)->toBeTrue()
        ->and(DB::connection('house')->table('audits')->where('auditable_id', $amenity->id)->value('event'))->toBe('created')
        ->and(app(ListAmenities::class)->query($this->actor, $this->house->id)->pluck('name_de')->all())->toBe(['Balkon']);
});

it('requires both names and a german name unique per house', function () {
    expect(amenityErrors(fn () => ($this->save)([])))->toBe(['name_de', 'name_en']);

    ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);

    expect(amenityErrors(fn () => ($this->save)(['name_de' => 'Balkon', 'name_en' => 'x'])))->toBe(['name_de']);
});

it('writes only into the selected house', function () {
    ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
    enterTestHouse(readyHouse('B'));

    expect(DB::connection('house')->table('amenities')->count())->toBe(0);
});

it('changes only the keys that were sent', function () {
    $amenity = ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony', 'is_active' => false]);

    $changed = ($this->save)(['name_en' => 'Terrace'], $amenity->id)->fresh();

    expect([$changed->name_de, $changed->name_en, $changed->is_active])->toBe(['Balkon', 'Terrace', false])
        ->and(amenityErrors(fn () => ($this->save)(['name_de' => ''], $amenity->id)))->toBe(['name_de'])
        ->and(amenityErrors(fn () => ($this->save)(['name_de' => 'Balkon'], $amenity->id)))->toBe([]);
});

it('refuses saving without the manage right', function () {
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
})->throws(AuthorizationException::class);

/** REST-Aufruf mit Token des Benutzers im Testhaus. */
function amenityApi(User $user, string $method, string $path, array $data = [], ?int $houseId = null)
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($user->createToken('t')->plainTextToken)
        ->json($method, apiUrl($path), $data, ['X-House-Id' => (string) ($houseId ?? test()->house->id)]);
}

/** Benutzer im Testhaus ohne jedes Stammdaten-Recht. */
function userWithoutMasterData(): User
{
    return User::factory()->withRoleIn(test()->house, AccessRole::factory()->create())->create();
}

it('lists amenities via REST with the view right only', function () {
    ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
    $viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    amenityApi($viewer, 'GET', 'amenities')->assertOk()
        ->assertJsonPath('data.0.name_de', 'Balkon')->assertJsonPath('meta.total', 1);
    amenityApi(userWithoutMasterData(), 'GET', 'amenities')->assertForbidden();
});

it('creates and patches via REST with the manage right only', function () {
    $viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();
    $data = ['name_de' => 'Balkon', 'name_en' => 'Balcony', 'is_active' => false];

    amenityApi($viewer, 'POST', 'amenities', $data)->assertForbidden();
    $id = amenityApi($this->actor, 'POST', 'amenities', $data)->assertCreated()->json('data.id');

    amenityApi($viewer, 'PATCH', "amenities/{$id}", ['name_en' => 'Nope'])->assertForbidden();
    amenityApi($this->actor, 'PATCH', "amenities/{$id}", ['name_en' => 'Terrace'])->assertOk()
        ->assertJsonPath('data', ['id' => $id, 'name_de' => 'Balkon', 'name_en' => 'Terrace', 'is_active' => false]);
});

it('refuses a foreign house and resolves ids only after the right check', function () {
    $foreign = readyHouse('B');
    $viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    amenityApi($this->actor, 'GET', 'amenities', houseId: $foreign->id)->assertForbidden();
    amenityApi($viewer, 'PATCH', 'amenities/999999', ['name_en' => 'x'])->assertForbidden();
    amenityApi($this->actor, 'PATCH', 'amenities/999999', ['name_en' => 'x'])->assertNotFound();
});

function amenityTool(User $user, string $tool, array $arguments = [])
{
    return PmsServer::actingAs($user)->tool($tool, ['house_id' => test()->house->id] + $arguments);
}

it('lists amenities via MCP with the view right only', function () {
    ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
    $viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    amenityTool($viewer, ListAmenitiesTool::class)->assertOk()->assertSee('Balkon');
    amenityTool(userWithoutMasterData(), ListAmenitiesTool::class)->assertHasErrors();
});

it('saves via MCP with the manage right only and changes only sent fields', function () {
    $viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();
    $data = ['name_de' => 'Balkon', 'name_en' => 'Balcony', 'is_active' => false];

    amenityTool($viewer, SaveAmenityTool::class, $data)->assertHasErrors();
    expect(Amenity::query()->count())->toBe(0);

    amenityTool($this->actor, SaveAmenityTool::class, $data)->assertOk();
    $id = Amenity::query()->sole()->id;

    amenityTool($viewer, SaveAmenityTool::class, ['id' => $id, 'name_en' => 'Nope'])->assertHasErrors();
    amenityTool($this->actor, SaveAmenityTool::class, ['id' => $id, 'name_en' => 'Terrace'])->assertOk();

    expect(Amenity::query()->sole()->only(['name_de', 'name_en', 'is_active']))
        ->toBe(['name_de' => 'Balkon', 'name_en' => 'Terrace', 'is_active' => false]);
});
