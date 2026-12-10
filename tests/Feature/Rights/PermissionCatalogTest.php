<?php

use App\Support\Rights\PermissionCatalog;
use Illuminate\Support\Facades\File;

/** @return list<string> Rechteschlüssel, die als Literal an can()/canAny()/authorize() übergeben werden. */
function permissionLiteralsInCanCalls(string $source): array
{
    preg_match_all('/\b(?:can|canAny|authorize)\s*(\((?:[^()]++|(?1))*\))/', $source, $calls);
    preg_match_all(
        '/[\'"](users\.view|users\.rights\.[\w.]*|users\.roles\.[\w.]*|audit\.[\w.]*|masterdata\.[\w.]*|units\.[\w.]*|translations\.[\w.]*)[\'"]/',
        implode("\n", $calls[1]),
        $literals,
    );

    return $literals[1];
}

it('contains exactly the eight permissions grouped by area', function () {
    expect(PermissionCatalog::keys())->toBe(['users.view', 'users.rights.manage', 'users.roles.assign', 'audit.view', 'masterdata.view', 'masterdata.manage', 'units.block', 'translations.manage'])
        ->and(PermissionCatalog::grouped())->toBe([
            'users' => ['users.view', 'users.rights.manage', 'users.roles.assign'],
            'audit' => ['audit.view'],
            'masterdata' => ['masterdata.view', 'masterdata.manage'],
            'units' => ['units.block'],
            'translations' => ['translations.manage'],
        ]);
});

it('labels every permission and area in de and en', function (string $locale) {
    foreach (PermissionCatalog::grouped() as $area => $keys) {
        expect(trans("pms.permission.groups.{$area}", [], $locale))->not->toStartWith('pms.');
        foreach ($keys as $key) {
            expect(trans("pms.permission.{$key}.label", [], $locale))->not->toStartWith('pms.')
                ->and(trans("pms.permission.{$key}.helper", [], $locale))->not->toStartWith('pms.');
        }
    }
})->with(['de', 'en']);

it('accepts known keys and throws on unknown ones', function () {
    PermissionCatalog::assertKnown('audit.view');

    expect(fn () => PermissionCatalog::assertKnown('users.create'))->toThrow(InvalidArgumentException::class);
});

it('finds permission literals in can calls', function () {
    $source = <<<'CODE'
        $rights->can($user, CurrentHouse::id(), 'users.veiw' === $x ? 'audit.view' : 'users.rights.x');
        $rights->canAny($user, $house, ['users.roles.assign']);
        view('users.view');
        $gate->authorize($user, 'masterdata.manage');
        $rights->can($user, $house, 'units.block');
        GlobalPermission::authorize($user, 'translations.manage');
        CODE;

    expect(permissionLiteralsInCanCalls($source))->toBe(['audit.view', 'users.rights.x', 'users.roles.assign', 'masterdata.manage', 'units.block', 'translations.manage']);
});

it('uses only catalog keys in app and views', function () {
    $unknown = [];
    foreach (['app', 'resources/views'] as $directory) {
        foreach (File::allFiles(base_path($directory)) as $file) {
            foreach (permissionLiteralsInCanCalls($file->getContents()) as $key) {
                if (! in_array($key, PermissionCatalog::keys(), true)) {
                    $unknown[] = $file->getRelativePathname().': '.$key;
                }
            }
        }
    }

    expect($unknown)->toBe([]);
});
