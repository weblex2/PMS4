<?php

use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Support\Facades\Route;

it('shows the 403 page with logout form for inactive users', function () {
    $user = User::factory()->inactive()->create();

    $this->actingAs($user)->get('/admin')
        ->assertForbidden()
        ->assertSee('Kein Zugriff')
        ->assertSee('Ihr Konto ist deaktiviert')
        ->assertSee('<form method="POST" action="'.route('filament.admin.auth.logout').'"', false)
        ->assertSee('name="_token"', false)
        ->assertSee('Abmelden')
        ->assertSee('<html lang="de"', false);
});

it('shows the 404 page with a dashboard link', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin/gibt-es-nicht')
        ->assertNotFound()
        ->assertSee('Seite nicht gefunden')
        ->assertSee('Zum Dashboard')
        ->assertSee('href="'.url('/admin').'"', false);
});

it('shows the 419 page with a login link', function () {
    Route::middleware('web')->get('/_test/419', fn () => abort(419));

    $this->get('/_test/419')
        ->assertStatus(419)
        ->assertSee('Sitzung abgelaufen')
        ->assertSee('href="'.url('/admin/login').'"', false);
});

it('shows the english 403 for an active user with locale en', function () {
    Route::middleware(['web', 'auth', SetLocale::class])->get('/_test/forbidden', fn () => abort(403));
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->get('/_test/forbidden')
        ->assertForbidden()
        ->assertSee(trans('pms.errors.403.heading', [], 'en'))
        ->assertSee(trans('pms.errors.403.button', [], 'en'))
        ->assertSee('<html lang="en"', false)
        ->assertDontSee('Kein Zugriff');
});

it('always shows a german 403 for inactive users with locale en', function () {
    $user = User::factory()->inactive()->create(['locale' => 'en']);

    $this->actingAs($user)->get('/admin')
        ->assertForbidden()
        ->assertSee('Kein Zugriff');
});

it('shows a login link instead of logout for guests on 403', function () {
    Route::middleware('web')->get('/_test/forbidden-guest', fn () => abort(403));

    $this->get('/_test/forbidden-guest')
        ->assertForbidden()
        ->assertSee('Kein Zugriff')
        ->assertSee('href="'.url('/admin/login').'"', false)
        ->assertDontSee('<form', false);
});

it('loads no external fonts', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin/gibt-es-nicht')
        ->assertNotFound()
        ->assertDontSee('fonts.googleapis', false)
        ->assertDontSee('fonts.bunny', false);
});
