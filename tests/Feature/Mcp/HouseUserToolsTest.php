<?php

use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\Houses\CreateHouse;
use App\Mcp\Tools\Houses\GetHouse;
use App\Mcp\Tools\Houses\ListHouses;
use App\Mcp\Tools\Houses\SetHouseActive;
use App\Mcp\Tools\Houses\UpdateHouse;
use App\Mcp\Tools\Users\CreateUser;
use App\Mcp\Tools\Users\GetUser;
use App\Mcp\Tools\Users\ListUsers;
use App\Mcp\Tools\Users\SetUserActive;
use App\Mcp\Tools\Users\UpdateUser;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Mcp\Request;

beforeEach(function () {
    config(['pms.auto_provision' => false]);

    $this->admin = User::factory()->admin()->create();
    // Zweiter aktiver Admin: der Selbstschutz muss auch dann greifen.
    User::factory()->admin()->create();
    $this->user = User::factory()->create(['first_name' => 'Uta', 'locale' => 'de']);
    $this->house = House::factory()->create(['name' => 'Alpha']);
    $this->other = House::factory()->create(['name' => 'Beta']);
    $this->user->houses()->sync([$this->house->id]);
});

function asUser(User $user, string $tool, array $arguments = [])
{
    return PmsServer::actingAs($user)->tool($tool, $arguments);
}

function toolNames(User $user): array
{
    $token = $user->createToken('t')->plainTextToken;

    return array_column(mcpCall($token, 'tools/list')->assertOk()->json('result.tools'), 'name');
}

it('bietet Admins alle Tools an, anderen ohne Admin-Tools, und kein Profil- oder Token-Tool', function () {
    // Rechte-Tools sehen alle: was erlaubt ist, hängt am Haus.
    $read = ['whoami', 'list-houses', 'get-house', 'list-house-users', 'get-user-rights', 'set-user-roles', 'set-user-right', 'list-roles', 'list-amenities', 'save-amenity', 'list-room-types', 'save-room-type', 'list-rooms', 'save-room', 'add-bed', 'list-units', 'update-unit', 'list-unit-blocks', 'save-unit-block', 'delete-unit-block', 'list-tax-rates', 'save-tax-rate', 'set-tax-rate-value', 'delete-tax-rate-value', 'list-guest-categories', 'save-guest-category', 'list-meal-types', 'list-article-groups', 'list-articles', 'save-meal-type', 'save-article-group', 'save-article', 'list-translations', 'set-translation', 'reset-translation', 'list-languages', 'save-language'];
    $admin = ['create-house', 'update-house', 'set-house-active', 'list-users', 'get-user', 'create-user', 'update-user', 'set-user-active', 'list-number-sequences', 'save-number-sequence', 'delete-number-sequence'];

    expect(toolNames($this->admin))->toEqualCanonicalizing([...$read, ...$admin])
        ->and(toolNames($this->user))->toEqualCanonicalizing($read);
});

it('liest Häuser mit den Rechten des Benutzers', function () {
    asUser($this->admin, ListHouses::class)->assertOk()->assertSee(['Alpha', 'Beta']);
    asUser($this->user, ListHouses::class)->assertOk()->assertSee('Alpha')->assertDontSee('Beta');
    asUser($this->user, GetHouse::class, ['id' => $this->house->id])->assertOk()->assertSee('Alpha');
    asUser($this->user, GetHouse::class, ['id' => $this->other->id])->assertHasErrors()->assertDontSee('Beta');
    asUser($this->user, GetHouse::class)->assertHasErrors();
});

it('legt Häuser an, ändert und deaktiviert sie', function () {
    asUser($this->admin, CreateHouse::class, ['name' => 'Gamma'])->assertOk()->assertSee('Gamma');
    $house = House::query()->where('name', 'Gamma')->firstOrFail();

    asUser($this->admin, UpdateHouse::class, ['id' => $house->id, 'city' => 'Ulm'])->assertOk();
    asUser($this->admin, SetHouseActive::class, ['id' => $house->id, 'active' => '0'])->assertOk();

    expect($house->refresh()->only(['name', 'city', 'is_active']))->toBe(['name' => 'Gamma', 'city' => 'Ulm', 'is_active' => false]);
});

it('nimmt kein Logo an (D-07)', function (string $field) {
    asUser($this->admin, CreateHouse::class, ['name' => 'Gamma', $field => 'x.png'])->assertHasErrors();
    asUser($this->admin, UpdateHouse::class, ['id' => $this->house->id, 'name' => 'Neu', $field => null])->assertHasErrors();

    expect(House::query()->count())->toBe(2)->and($this->house->refresh()->name)->toBe('Alpha');
})->with(['logo_path', 'logo']);

it('lässt Nicht-Admins nichts ändern', function (string $tool, Closure $arguments) {
    $arguments = $arguments->call($this);

    asUser($this->user, $tool, $arguments)->assertHasErrors();

    // Auch ohne das Ausblenden in der Tool-Liste prüft die Action selbst.
    $this->actingAs($this->user);
    expect(fn () => app($tool)->handle(new Request($arguments)))->toThrow(AuthorizationException::class)
        ->and($this->user->refresh()->first_name)->toBe('Uta')
        ->and($this->house->refresh()->name)->toBe('Alpha')
        ->and($this->house->is_active)->toBeTrue()
        ->and(User::query()->count())->toBe(3)
        ->and(House::query()->count())->toBe(2);
})->with([
    'create-house' => [CreateHouse::class, fn () => ['name' => 'Gamma']],
    'update-house' => [UpdateHouse::class, fn () => ['id' => $this->house->id, 'name' => 'Neu']],
    'set-house-active' => [SetHouseActive::class, fn () => ['id' => $this->house->id, 'active' => false]],
    'list-users' => [ListUsers::class, fn () => []],
    'get-user' => [GetUser::class, fn () => ['id' => $this->user->id]],
    'create-user' => [CreateUser::class, fn () => ['first_name' => 'N', 'name' => 'N', 'email' => 'n@example.org']],
    'update-user (eigenes Profil, D-06)' => [UpdateUser::class, fn () => ['id' => $this->user->id, 'first_name' => 'Neu']],
    'set-user-active' => [SetUserActive::class, fn () => ['id' => $this->admin->id, 'active' => false]],
]);

it('liest, legt an und ändert Benutzer', function () {
    asUser($this->admin, ListUsers::class)->assertOk()->assertSee($this->user->email)->assertDontSee('password');
    asUser($this->admin, GetUser::class, ['id' => $this->user->id])->assertOk()->assertSee('Uta');
    asUser($this->admin, GetUser::class, ['id' => 999999])->assertHasErrors([__('pms.api_error.not_found')]);

    asUser($this->admin, CreateUser::class, ['first_name' => 'Nora', 'name' => 'Neu', 'email' => 'nora@example.org'])
        ->assertOk()->assertDontSee('password');
    asUser($this->admin, UpdateUser::class, ['id' => $this->user->id, 'locale' => 'en'])->assertOk();

    expect($this->user->refresh()->only(['first_name', 'locale']))->toBe(['first_name' => 'Uta', 'locale' => 'en'])
        ->and($this->user->houses()->count())->toBe(1)
        ->and(User::query()->where('email', 'nora@example.org')->value('is_admin'))->toBeFalsy();
});

it('nimmt Passwort und Admin-Kennzeichen nicht an (D-03)', function (string $field, mixed $value) {
    $before = $this->user->only(['password', 'is_admin']);

    asUser($this->admin, CreateUser::class, ['first_name' => 'N', 'name' => 'N', 'email' => 'n@example.org', $field => $value])->assertHasErrors();
    asUser($this->admin, UpdateUser::class, ['id' => $this->user->id, $field => $value])->assertHasErrors();

    expect($this->user->refresh()->only(['password', 'is_admin']))->toBe($before)
        ->and(User::query()->count())->toBe(3);
})->with([
    ['password', 'geheim12345'],
    ['password', null],
    ['password_confirmation', 'geheim12345'],
    ['is_admin', true],
    ['is_admin', false],
]);

it('verlangt beim Hausentzug mit Rechten eine Bestätigung', function () {
    $this->user->rolesInHouse($this->house->id)->attach(AccessRole::factory()->create()->id);
    $arguments = ['id' => $this->user->id, 'houses' => []];

    asUser($this->admin, UpdateUser::class, $arguments)
        ->assertHasErrors([__('pms.api_error.confirm_house_removal', ['houses' => (string) $this->house->id])]);
    expect($this->user->houses()->count())->toBe(1);

    asUser($this->admin, UpdateUser::class, $arguments + ['confirm_house_removal' => true])->assertOk();
    expect($this->user->houses()->count())->toBe(0);
});

it('verhindert die Selbst-Deaktivierung', function (string $tool, string $key, mixed $value) {
    asUser($this->admin, $tool, ['id' => $this->admin->id, $key => $value])
        ->assertHasErrors([__('pms.user.helpers.self_deactivate')]);

    expect($this->admin->refresh()->is_active)->toBeTrue();
})->with([
    [UpdateUser::class, 'is_active', 0],
    [UpdateUser::class, 'is_active', '0'],
    [SetUserActive::class, 'active', 0],
    [SetUserActive::class, 'active', '0'],
]);

it('(de)aktiviert einen anderen Benutzer', function () {
    asUser($this->admin, SetUserActive::class, ['id' => $this->user->id, 'active' => '0'])->assertOk();
    expect($this->user->refresh()->is_active)->toBeFalse();

    asUser($this->admin, SetUserActive::class, ['id' => $this->user->id])->assertHasErrors();
});
