<?php

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function mfaUser(array $recovery = ['rec-code-1', 'rec-code-2']): array
{
    $provider = AppAuthentication::make()->recoverable();
    $user = User::factory()->create();
    $secret = $provider->generateSecret();
    $provider->saveSecret($user, $secret);
    $provider->saveRecoveryCodes($user, $recovery);

    return [$user->fresh(), $secret, $provider];
}

function startLogin(User $user)
{
    return Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate');
}

it('has 2FA off by default and logs in with password only', function () {
    $user = User::factory()->create();

    expect($user->app_authentication_secret)->toBeNull();
    startLogin($user)->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($user);
});

it('asks for the code when 2FA is enabled', function () {
    [$user] = mfaUser();

    $c = startLogin($user);
    $c->assertNotSet('userUndertakingMultiFactorAuthentication', null);
    $this->assertGuest();
});

it('logs in with a correct TOTP code', function () {
    [$user, $secret, $provider] = mfaUser();

    startLogin($user)
        ->set('data.multiFactor.app.code', $provider->getCurrentCode($user))
        ->call('authenticate');
    $this->assertAuthenticatedAs($user);
});

it('rejects a wrong TOTP code', function () {
    [$user] = mfaUser();

    startLogin($user)
        ->set('data.multiFactor.app.code', '000000')
        ->call('authenticate')
        ->assertHasErrors(['data.multiFactor.app.code']);
    $this->assertGuest();
});

it('accepts a recovery code once only', function () {
    [$user] = mfaUser();

    startLogin($user)
        ->set('data.multiFactor.app.useRecoveryCode', true)->set('data.multiFactor.app.recoveryCode', 'rec-code-1')
        ->call('authenticate');
    $this->assertAuthenticatedAs($user);
    auth()->logout();

    startLogin($user)
        ->set('data.multiFactor.app.useRecoveryCode', true)->set('data.multiFactor.app.recoveryCode', 'rec-code-1')
        ->call('authenticate');
    $this->assertGuest();
});

it('stores the secret encrypted and hides secrets from arrays', function () {
    [$user, $secret] = mfaUser();

    $raw = DB::table('users')->where('id', $user->id)->value('app_authentication_secret');
    $rawCodes = DB::table('users')->where('id', $user->id)->value('app_authentication_recovery_codes');
    expect($raw)->not->toBe($secret)->not->toContain($secret)
        ->and($rawCodes)->not->toContain('rec-code')
        ->and($user->toArray())->not->toHaveKeys(['app_authentication_secret', 'app_authentication_recovery_codes']);
});

it('keeps secrets out of audit entries', function () {
    [$user, $secret] = mfaUser();

    foreach (DB::table('audits')->get() as $row) {
        expect($row->new_values.$row->old_values)
            ->not->toContain('app_authentication')
            ->not->toContain($secret);
    }
});

it('shows the 2FA section on the profile page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin/profile')->assertOk()
        ->assertSee('Ausgeschaltet')->assertSee('Authenticator');
});

it('can switch 2FA off again', function () {
    [$user, , $provider] = mfaUser();

    $provider->saveSecret($user, null);
    $provider->saveRecoveryCodes($user, null);

    expect($user->fresh()->app_authentication_secret)->toBeNull();
    startLogin($user->fresh())->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($user);
});
