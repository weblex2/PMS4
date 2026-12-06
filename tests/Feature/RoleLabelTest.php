<?php

use App\Enums\Role;

it('translates role labels to german', function () {
    app()->setLocale('de');

    expect(Role::Admin->label())->toBe('Admin')
        ->and(Role::Reception->label())->toBe('Rezeption')
        ->and(Role::Housekeeping->label())->toBe('Housekeeping')
        ->and(Role::Accounting->label())->toBe('Buchhaltung');
});

it('translates role labels to english', function () {
    app()->setLocale('en');

    expect(Role::Admin->label())->toBe('Admin')
        ->and(Role::Reception->label())->toBe('Reception')
        ->and(Role::Housekeeping->label())->toBe('Housekeeping')
        ->and(Role::Accounting->label())->toBe('Accounting');
});

it('contains no literal role names', function () {
    $source = file_get_contents(app_path('Enums/Role.php'));

    expect($source)->toContain("__('pms.roles.'")
        ->and($source)->not->toContain('Rezeption')
        ->and($source)->not->toContain('Buchhaltung');
});
