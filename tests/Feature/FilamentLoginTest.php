<?php

use App\Models\User;

it('shows the german login page', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('Anmelden')
        ->assertSee('E-Mail-Adresse')
        ->assertSee('Passwort')
        ->assertSee('Angemeldet bleiben')
        ->assertDontSee('Passwort vergessen')
        ->assertDontSee('erstellen Sie ein Konto');
});

it('redirects guests to login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('lets active users into the panel', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin')->assertOk();
});

it('blocks inactive users', function () {
    $user = User::factory()->create(['is_active' => false]);

    expect($user->fresh()->is_active)->toBeFalse();
    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('stores german as default locale for new users', function () {
    $user = User::factory()->create();

    expect($user->fresh()->locale)->toBe('de');
});
