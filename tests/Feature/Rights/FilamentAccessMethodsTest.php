<?php

use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\Roles\Pages\RolesMatrix;
use Illuminate\Support\Facades\File;

// UI-SPEC Acceptance Check 14 / R7: keine Resource und keine Page erbt ihren Zugriff stillschweigend (T-01.1-28).

/** @return list<class-string> */
function filamentClasses(string $directory, string $pattern): array
{
    return collect(File::allFiles(app_path($directory)))
        ->map(fn (SplFileInfo $file): string => $file->getPathname())
        ->filter(fn (string $path): bool => (bool) preg_match($pattern, $path))
        ->map(fn (string $path): string => 'App\\'.str_replace('/', '\\', substr($path, strlen(app_path()) + 1, -4)))
        ->sort()->values()->all();
}

/** Methoden, die die Klasse selbst deklariert (nicht nur erbt). */
function undeclaredMethods(string $class, array $methods): array
{
    $reflection = new ReflectionClass($class);

    return array_values(array_filter($methods, fn (string $method): bool => ! $reflection->hasMethod($method)
        || $reflection->getMethod($method)->getFileName() !== $reflection->getFileName()));
}

it('declares the access methods in every resource', function () {
    $resources = filamentClasses('Filament/Resources', '/Resource\.php$/');

    expect(count($resources))->toBeGreaterThanOrEqual(3);
    foreach ($resources as $resource) {
        // Haus-Resources deklarieren den Zugriff ausdrücklich über den Trait (Verhalten: MasterData/AccessTest).
        if (in_array(HouseMasterDataAccess::class, class_uses_recursive($resource), true)) {
            continue;
        }

        expect(undeclaredMethods($resource, ['canViewAny', 'canCreate', 'canEdit', 'canDelete']))->toBe([], $resource);
    }
});

it('declares canAccess in every page', function () {
    $pages = array_values(array_filter(
        filamentClasses('Filament/Pages', '/\.php$/'),
        fn (string $class): bool => ! str_starts_with($class, 'App\\Filament\\Pages\\Auth\\'),
    ));

    expect(count($pages))->toBeGreaterThanOrEqual(3);
    foreach ([...$pages, RolesMatrix::class] as $page) {
        expect(undeclaredMethods($page, ['canAccess']))->toBe([], $page);
    }
});
