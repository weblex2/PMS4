<?php

use App\Filament\Pages\ApiTokens;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

function tokenPage(?int $userId = null)
{
    return Livewire::withQueryParams($userId === null ? [] : ['user' => $userId])->test(ApiTokens::class);
}

it('zeigt ohne user-Parameter nur die eigenen Tokens', function () {
    $own = $this->user->createToken('eigener')->accessToken;
    $foreign = $this->admin->createToken('fremder')->accessToken;
    $this->actingAs($this->user);

    tokenPage()->assertOk()
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign])
        ->assertTableColumnExists('name')
        ->assertTableColumnExists('created_at')
        ->assertTableColumnExists('last_used_at');
});

it('erlaubt ?user nur Admins', function () {
    $token = $this->user->createToken('t')->accessToken;

    $this->actingAs($this->user);
    tokenPage($this->admin->id)->assertForbidden();

    $this->actingAs($this->admin);
    tokenPage($this->user->id)->assertOk()->assertCanSeeTableRecords([$token]);
});

it('prüft auch bei Folgeanfragen', function () {
    $this->actingAs($this->admin);
    $page = tokenPage($this->user->id)->assertOk();

    $this->admin->forceFill(['is_admin' => false])->save();

    $page->call('$refresh')->assertForbidden();
});

it('zeigt den Klartext nach dem Erstellen genau einmal', function () {
    $this->actingAs($this->admin);

    $page = tokenPage($this->user->id)
        ->callAction('create', ['name' => 'Laptop'])
        ->assertHasNoActionErrors()
        ->assertNoRedirect();

    $token = PersonalAccessToken::query()->sole();
    expect($token->tokenable_id)->toBe($this->user->id);

    preg_match('/'.$token->id.'\|[A-Za-z0-9]+/', $page->html(), $match);
    expect($match)->not->toBeEmpty()
        ->and(PersonalAccessToken::findToken($match[0])?->id)->toBe($token->id)
        ->and(json_encode(session()->all()))->not->toContain($match[0])
        ->and(json_encode($page->snapshot))->not->toContain($match[0]);
    $page->assertCanSeeTableRecords([$token]);

    $page->call('$refresh')->assertDontSee($match[0]);
});

it('verlangt beim Erstellen einen Namen', function () {
    $this->actingAs($this->user);

    tokenPage()->callAction('create', ['name' => ''])->assertHasActionErrors(['name' => 'required']);

    expect(PersonalAccessToken::count())->toBe(0);
});

it('widerruft nach Rückfrage', function () {
    $token = $this->user->createToken('t')->accessToken;
    $this->actingAs($this->user);

    tokenPage()
        ->assertActionExists(TestAction::make('revoke')->table($token), fn ($action) => $action->isConfirmationRequired())
        ->callAction(TestAction::make('revoke')->table($token))
        ->assertCanNotSeeTableRecords([$token]);

    expect(PersonalAccessToken::count())->toBe(0);
});

it('verlinkt aus dem Profil und der Benutzerliste', function () {
    $this->actingAs($this->admin);

    Livewire::test(EditProfile::class)->assertActionHasUrl('apiTokens', ApiTokens::getUrl());
    Livewire::test(ListUsers::class)->assertActionHasUrl(
        TestAction::make('apiTokens')->table($this->user),
        ApiTokens::getUrl(['user' => $this->user->id]),
    );

    $this->get(ApiTokens::getUrl(['user' => $this->user->id]))->assertOk();
});
