<?php

use App\Models\AccessRole;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['pms.auto_provision' => false]);

    $this->admin = User::factory()->admin()->create();
    // Zweiter aktiver Admin: der Selbstschutz muss auch dann greifen.
    User::factory()->admin()->create();
    $this->user = User::factory()->create(['first_name' => 'Uta', 'locale' => 'de']);
    $this->house = House::factory()->create();
    $this->other = House::factory()->create();
    $this->user->houses()->sync([$this->house->id, $this->other->id]);

    $this->adminToken = $this->admin->createToken('a')->plainTextToken;
    $this->userToken = $this->user->createToken('u')->plainTextToken;
});

function newUser(array $data = []): array
{
    return $data + ['first_name' => 'Nora', 'name' => 'Neu', 'email' => 'nora@example.org'];
}

it('listet und zeigt Benutzer', function () {
    apiGet($this->adminToken, 'users')->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonMissingPath('data.0.password');

    apiGet($this->adminToken, 'users/'.$this->user->id)->assertOk()
        ->assertJsonPath('data.email', $this->user->email)
        ->assertJsonPath('data.house_ids', [$this->house->id, $this->other->id]);

    apiGet($this->adminToken, 'users/999999')->assertNotFound();
});

it('lässt nur Admins an die Benutzer', function (string $method, string $path) {
    $path = str_replace('{self}', (string) $this->user->id, $path);

    apiSend($method, $this->userToken, $path, newUser(['active' => false]))->assertForbidden();

    expect($this->user->refresh()->first_name)->toBe('Uta')
        ->and($this->user->is_active)->toBeTrue()
        ->and(User::query()->count())->toBe(3);
})->with([
    ['GET', 'users'],
    ['GET', 'users/{self}'],
    ['GET', 'users/999999'],
    ['POST', 'users'],
    ['PATCH', 'users/{self}'],
    ['PATCH', 'users/999999'],
    ['PUT', 'users/{self}/active'],
]);

it('hat keine Route zum Ändern des eigenen Profils (D-06)', function () {
    $methods = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => $route->uri() === 'api/v1/me')
        ->flatMap->methods()->unique()->values()->all();

    expect($methods)->toBe(['GET', 'HEAD']);
});

it('legt einen Benutzer mit unbekanntem Zufallspasswort an', function () {
    $response = apiSend('POST', $this->adminToken, 'users', newUser(['houses' => [$this->house->id]]))
        ->assertCreated()
        ->assertJsonPath('data.is_admin', false)
        ->assertJsonPath('data.house_ids', [$this->house->id]);

    $user = User::query()->where('email', 'nora@example.org')->firstOrFail();

    expect($response->getContent())->not->toContain('password')->not->toContain($user->password)
        ->and(Hash::isHashed($user->password))->toBeTrue()
        ->and(Hash::check('', $user->password))->toBeFalse()
        ->and(Audit::query()->get()->toJson())->not->toContain('password')->not->toContain('$2y$');
});

it('nimmt Passwort und Admin-Kennzeichen nicht an (D-03)', function (string $field, mixed $value) {
    apiSend('POST', $this->adminToken, 'users', newUser([$field => $value]))->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => [$field]]]);

    $before = $this->user->only(['password', 'is_admin', 'locale']);
    apiSend('PATCH', $this->adminToken, 'users/'.$this->user->id, [$field => $value, 'locale' => 'en'])->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => [$field]]]);

    expect($this->user->refresh()->only(['password', 'is_admin', 'locale']))->toBe($before)
        ->and(User::query()->count())->toBe(3);
})->with([
    ['password', 'geheim12345'],
    ['password', null],
    ['password_confirmation', 'geheim12345'],
    ['is_admin', true],
    ['is_admin', false],
]);

it('ändert bei PATCH nur die gesendeten Felder', function () {
    $before = $this->user->only(['first_name', 'name', 'email', 'password', 'is_active']);

    apiSend('PATCH', $this->adminToken, 'users/'.$this->user->id, ['locale' => 'en'])->assertOk()
        ->assertJsonPath('data.locale', 'en');

    expect($this->user->refresh()->only(array_keys($before)))->toBe($before)
        ->and($this->user->houses()->count())->toBe(2);
});

it('verlangt beim Hausentzug mit Rechten eine Bestätigung', function (string $kind) {
    if ($kind === 'role') {
        $this->user->rolesInHouse($this->other->id)->attach(AccessRole::factory()->create()->id);
    } else {
        DB::table('user_house_permissions')->insert([
            'user_id' => $this->user->id, 'house_id' => $this->other->id, 'permission' => 'audit.view', 'effect' => 'allow',
        ]);
    }
    $data = ['houses' => [$this->house->id]];

    apiSend('PATCH', $this->adminToken, 'users/'.$this->user->id, $data)->assertStatus(409)
        ->assertJsonPath('error.code', 'conflict');
    apiSend('PATCH', $this->adminToken, 'users/'.$this->user->id, $data + ['confirm_house_removal' => 'ja'])->assertStatus(409);
    expect($this->user->houses()->count())->toBe(2);

    apiSend('PATCH', $this->adminToken, 'users/'.$this->user->id, $data + ['confirm_house_removal' => true])->assertOk()
        ->assertJsonPath('data.house_ids', [$this->house->id]);
})->with(['role', 'exception']);

it('entzieht ein Haus ohne Rechte ohne Bestätigung', function () {
    apiSend('PATCH', $this->adminToken, 'users/'.$this->user->id, ['houses' => [$this->house->id]])->assertOk();
});

it('meldet ungültige Häuser mit 422', function (mixed $houses) {
    apiSend('PATCH', $this->adminToken, 'users/'.$this->user->id, ['houses' => $houses])->assertStatus(422);

    expect($this->user->houses()->count())->toBe(2);
})->with([['abc'], [['abc']], [null]]);

it('(de)aktiviert einen anderen Benutzer', function () {
    apiSend('PUT', $this->adminToken, 'users/'.$this->user->id.'/active', ['active' => '0'])->assertOk()
        ->assertJsonPath('data.is_active', false);
    apiSend('PATCH', $this->adminToken, 'users/'.$this->user->id, ['is_active' => true])->assertOk()
        ->assertJsonPath('data.is_active', true);
    apiSend('PUT', $this->adminToken, 'users/'.$this->user->id.'/active', [])->assertStatus(422);
});

it('verhindert die Selbst-Deaktivierung', function (string $method, string $suffix, string $key, mixed $value) {
    apiSend($method, $this->adminToken, 'users/'.$this->admin->id.$suffix, [$key => $value])->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['is_active']]]);

    expect($this->admin->refresh()->is_active)->toBeTrue();
})->with([
    ['PATCH', '', 'is_active', false],
    ['PATCH', '', 'is_active', 0],
    ['PATCH', '', 'is_active', '0'],
    ['PUT', '/active', 'active', false],
    ['PUT', '/active', 'active', 0],
    ['PUT', '/active', 'active', '0'],
]);

it('schützt den letzten Admin', function () {
    User::query()->where('is_admin', true)->whereKeyNot($this->admin->id)->update(['is_active' => false]);

    apiSend('PUT', $this->adminToken, 'users/'.$this->admin->id.'/active', ['active' => false])->assertStatus(422);

    expect($this->admin->refresh()->is_active)->toBeTrue();
});
