<?php

// Angemeldete Admin-Prüfung (01.1-LIVE-RUNBOOK.md, Abschnitt 3b; ab 03-04 mit den Stammdaten-Seiten). Hinterlässt keine Schreibspuren.

use App\Actions\Houses\AccessibleHouses;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

$base = '/var/www/pms';
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
config(['session.driver' => 'array', 'cache.default' => 'array']);

$get = function (string $path, ?User $user = null) use ($kernel): int {
    auth()->forgetGuards();
    app('session')->driver()->flush();
    if ($user) {
        auth()->guard('web')->setUser($user);
    }

    return $kernel->handle(Request::create('http://localhost'.$path))->getStatusCode();
};

$failed = false;
DB::beginTransaction();
try {
    $migrated = DB::table('migrations')->where('migration', 'like', '2026\_12\_07\_100004%')->exists();
    $query = User::query()->where('is_active', true);
    $admins = ($migrated
        ? $query->where('is_admin', true)
        : $query->whereHas('roles', fn ($q) => $q->where('name', 'admin')))->orderBy('id')->get();

    if ($admins->isEmpty()) {
        echo "FEHLER: kein aktiver Admin\n";
        $failed = true;
    }

    $status = $get('/admin');
    echo "ohne Anmeldung: /admin {$status}\n";
    $failed = $failed || $status === 200;

    $paths = ['/admin', '/admin/users', '/admin/houses'];
    if (collect(Route::getRoutes())->contains(fn ($route) => $route->uri() === 'admin/roles')) {
        $paths[] = '/admin/roles';
    }
    $uris = collect(Route::getRoutes())->map(fn ($route) => $route->uri());
    foreach (['amenities', 'room-types', 'rooms', 'unit-blocks', 'tax-rates', 'meal-types', 'guest-categories',
        'article-groups', 'articles', 'number-sequences'] as $page) {
        if ($uris->contains("admin/{$page}")) {
            $paths[] = "/admin/{$page}";
        }
    }

    foreach ($admins as $admin) {
        $houses = app(AccessibleHouses::class)->forUser($admin)->count();
        $results = [];
        $ok = $houses > 0;
        foreach ($paths as $path) {
            $status = $get($path, $admin);
            $results[] = "{$path} {$status}";
            $ok = $ok && $status === 200;
        }
        echo "Benutzer {$admin->id}: Häuser {$houses}, ".implode(', ', $results).', '.($ok ? 'OK' : 'FEHLER')."\n";
        $failed = $failed || ! $ok;
    }
} catch (Throwable $e) {
    echo 'FEHLER: '.$e::class."\n";
    $failed = true;
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
}

exit($failed ? 1 : 0);
