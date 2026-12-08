<?php

use App\Exceptions\HouseRemovalNeedsConfirmation;
use App\Exceptions\HouseUnavailable;
use App\Mcp\Tools\PmsTool;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server;

/** Nur für den Test: wirft die gewünschte Exception. */
class BoomTool extends PmsTool
{
    protected function execute(Request $request): never
    {
        throw match ($request->get('kind')) {
            'validation' => ValidationException::withMessages(['feld' => 'Feld ist falsch.']),
            'authorization' => new AuthorizationException,
            'house' => new HouseUnavailable(new RuntimeException('geheimes-passwort')),
            'removal' => new HouseRemovalNeedsConfirmation([7]),
            default => new RuntimeException('geheimes-passwort'),
        };
    }
}

class BoomServer extends Server
{
    protected array $tools = [BoomTool::class];
}

beforeEach(function () {
    $this->user = User::factory()->create();
    Exceptions::fake();
});

it('verbirgt unerwartete Fehler auch bei APP_DEBUG und meldet sie', function () {
    config(['app.debug' => true]);

    BoomServer::actingAs($this->user)->tool(BoomTool::class)
        ->assertHasErrors([__('pms.api_error.server_error')])
        ->assertDontSee(['geheimes-passwort', 'RuntimeException']);

    Exceptions::assertReported(RuntimeException::class);
});

it('liefert erwartete Fehler verständlich', function (string $kind, Closure $message) {
    BoomServer::actingAs($this->user)->tool(BoomTool::class, ['kind' => $kind])
        ->assertHasErrors([$message()])
        ->assertDontSee('geheimes-passwort');
})->with([
    'validation' => ['validation', fn () => 'Feld ist falsch.'],
    'authorization' => ['authorization', fn () => 'This action is unauthorized.'],
    'house' => ['house', fn () => __('pms.api_error.house_unavailable')],
    'removal' => ['removal', fn () => __('pms.api_error.confirm_house_removal', ['houses' => '7'])],
]);
