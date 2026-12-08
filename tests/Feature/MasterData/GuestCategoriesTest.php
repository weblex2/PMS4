<?php

use App\Actions\MasterData\SaveGuestCategory;
use App\Filament\Resources\GuestCategories\Pages\CreateGuestCategory;
use App\Filament\Resources\GuestCategories\Pages\ListGuestCategories;
use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\MasterData\ListGuestCategories as ListTool;
use App\Mcp\Tools\MasterData\SaveGuestCategory as SaveTool;
use App\Models\AccessRole;
use App\Models\House\GuestCategory;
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
    $this->save = fn (array $data, ?int $id = null) => app(SaveGuestCategory::class)->handle($this->actor, $this->house->id, $data, $id);
});

function guestErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

function guestApi(User $user, string $method, string $path, array $data = [])
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($user->createToken('t')->plainTextToken)
        ->json($method, apiUrl($path), $data, ['X-House-Id' => (string) test()->house->id]);
}

it('validates names and the age range', function () {
    $names = ['name_de' => 'Kind', 'name_en' => 'Child'];

    expect(guestErrors(fn () => ($this->save)([])))->toBe(['name_de', 'name_en'])
        ->and(guestErrors(fn () => ($this->save)([...$names, 'age_from' => -1])))->toBe(['age_from'])
        ->and(guestErrors(fn () => ($this->save)([...$names, 'age_to' => 121])))->toBe(['age_to'])
        ->and(guestErrors(fn () => ($this->save)([...$names, 'age_from' => 12, 'age_to' => 11])))->toBe(['age_to']);

    $child = ($this->save)([...$names, 'age_from' => 6, 'age_to' => 6, 'is_companion' => true]);

    expect($child->fresh()->is_companion)->toBeTrue()
        ->and(guestErrors(fn () => ($this->save)($names)))->toBe(['name_de'])
        // Grenzen gelten auch gegen den gespeicherten Stand
        ->and(guestErrors(fn () => ($this->save)(['age_from' => 7], $child->id)))->toBe(['age_to'])
        ->and(($this->save)(['age_to' => null], $child->id)->age_to)->toBeNull();
});

it('changes seeded categories and keeps everything that was not sent', function () {
    $seeded = GuestCategory::where('name_de', 'Lehrer')->firstOrFail();
    ($this->save)(['age_from' => 18, 'age_to' => 99, 'is_active' => false], $seeded->id);

    guestApi($this->actor, 'PATCH', "guest-categories/{$seeded->id}", ['name_en' => 'Tutor'])->assertOk()
        ->assertJsonPath('data', [
            'id' => $seeded->id, 'name_de' => 'Lehrer', 'name_en' => 'Tutor',
            'age_from' => 18, 'age_to' => 99, 'is_companion' => true, 'is_active' => false,
        ]);
});

it('guards every REST route', function () {
    $nobody = User::factory()->withRoleIn($this->house, AccessRole::factory()->create())->create();
    $data = ['name_de' => 'Kind', 'name_en' => 'Child'];

    guestApi($this->viewer, 'POST', 'guest-categories', $data)->assertForbidden();
    $id = guestApi($this->actor, 'POST', 'guest-categories', $data)->assertCreated()->json('data.id');
    guestApi($this->viewer, 'GET', 'guest-categories')->assertOk()->assertJsonPath('meta.total', 6);
    guestApi($nobody, 'GET', 'guest-categories')->assertForbidden();
    guestApi($this->viewer, 'PATCH', "guest-categories/{$id}", ['name_en' => 'x'])->assertForbidden();
});

it('guards every MCP tool', function () {
    $as = fn (User $user, string $tool, array $args = []) => PmsServer::actingAs($user)
        ->tool($tool, ['house_id' => $this->house->id, ...$args]);
    $data = ['name_de' => 'Kind', 'name_en' => 'Child'];

    $as($this->viewer, ListTool::class)->assertOk()->assertSee('Lehrer');
    $as(User::factory()->create(), ListTool::class)->assertHasErrors();
    $as($this->viewer, SaveTool::class, $data)->assertHasErrors();
    $as($this->actor, SaveTool::class, $data)->assertOk();

    expect(GuestCategory::where('name_de', 'Kind')->count())->toBe(1);
});

it('refuses saving without the manage right', function () {
    $this->actor = $this->viewer;

    ($this->save)(['name_de' => 'Kind', 'name_en' => 'Child']);
})->throws(AuthorizationException::class);

it('creates in the panel and shows names in the language of the user', function () {
    Livewire::test(CreateGuestCategory::class)
        ->fillForm(['name_de' => 'Kind', 'name_en' => 'Child', 'age_from' => 6])
        ->call('create')->assertHasNoFormErrors();
    $child = GuestCategory::where('name_de', 'Kind')->firstOrFail();

    app()->setLocale('de');
    Livewire::test(ListGuestCategories::class)->assertTableColumnStateSet('name', 'Kind', $child);
    app()->setLocale('en');
    Livewire::test(ListGuestCategories::class)->assertTableColumnStateSet('name', 'Child', $child);
});
