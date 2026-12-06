<?php

it('loads no external fonts on the login page', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('PMS')
        ->assertDontSee('fonts.bunny.net')
        ->assertDontSee('fonts.googleapis.com');
});

it('configures the theme css with local inter and ui spec tokens', function () {
    $css = file_get_contents(base_path('resources/css/filament/admin/theme.css'));

    expect($css)
        ->toContain('@fontsource-variable/inter')
        ->toContain('--font-weight-medium: 600')
        ->toContain('--text-3xl: 1.75rem')
        ->toContain('#115E59');
});

it('registers the theme as vite input without bunny fonts', function () {
    $vite = file_get_contents(base_path('vite.config.js'));

    expect($vite)
        ->toContain('resources/css/filament/admin/theme.css')
        ->not->toContain('bunny(');
});

it('registers the petrol palette in the panel provider', function () {
    $provider = file_get_contents(base_path('app/Providers/Filament/AdminPanelProvider.php'));

    expect($provider)
        ->toContain("'#115E59'")
        ->toContain("'#0F766E'")
        ->toContain("'#B91C1C'")
        ->toContain('Color::Slate');
});
