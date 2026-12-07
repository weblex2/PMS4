<?php

use App\Models\House;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

// Automatisierte Abnahme-Checks der Phase 1 (UI-SPEC „Acceptance Checks“ 2, 4, 7, 9, 10; D-R14; XSS).

/** Beschriftungen der Navigationseinträge aus dem gerenderten HTML. */
function navigationLabels(string $html): array
{
    preg_match_all('/<span[^>]*class="[^"]*fi-sidebar-item-label[^"]*"[^>]*>(.*?)<\/span>/s', $html, $matches);

    return array_values(array_unique(array_map(fn (string $m) => trim(html_entity_decode(strip_tags($m))), $matches[1])));
}

/** Dateiinhalt ohne PHP- und Blade-Kommentare. */
function sourceWithoutComments(string $path): string
{
    return preg_replace(['/\{\{--.*?--\}\}/s', '#/\*.*?\*/#s', '#(?<![:\'"])//[^\n]*#'], '', File::get($path));
}

/** @return array<string, string> Pfad => Inhalt ohne Kommentare */
function sourcesIn(string ...$directories): array
{
    $sources = [];
    foreach ($directories as $directory) {
        foreach (File::allFiles(base_path($directory)) as $file) {
            $sources[$file->getPathname()] = sourceWithoutComments($file->getPathname());
        }
    }

    return $sources;
}

it('shows all navigation entries to admins', function () {
    $html = $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk()->getContent();

    expect(navigationLabels($html))->toContain('Dashboard', 'Häuser', 'Benutzer');
});

it('hides administration from non-admin roles and denies direct access', function (string $role) {
    $this->actingAs(User::factory()->withRoleIn(House::factory()->create(), startRole($role))->create());

    $labels = navigationLabels($this->get('/admin')->assertOk()->getContent());

    expect($labels)->toContain('Dashboard')->not->toContain('Häuser')->not->toContain('Benutzer');
    $this->get('/admin/houses')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();
})->with(['Rezeption', 'Housekeeping', 'Buchhaltung']);

it('shows the english 403 to an active reception user with locale en', function () {
    $user = User::factory()->withRoleIn(House::factory()->create(), startRole('Rezeption'))->create(['locale' => 'en']);

    $this->actingAs($user)->get('/admin/users')
        ->assertForbidden()
        ->assertSee(trans('pms.errors.403.heading', [], 'en'));
});

it('shows the german 403 to an inactive user with locale en', function () {
    // Filament Authenticate läuft vor SetLocale (dokumentiertes Verhalten).
    $user = User::factory()->inactive()->withRoleIn(House::factory()->create(), startRole('Rezeption'))->create(['locale' => 'en']);

    $this->actingAs($user)->get('/admin/users')
        ->assertForbidden()
        ->assertSee(trans('pms.errors.403.heading', [], 'de'));
});

it('renders the house form fields in the S6 order', function () {
    $html = $this->actingAs(User::factory()->admin()->create())->get('/admin/houses/create')->assertOk()->getContent();

    $fields = ['name', 'is_active', 'street', 'zip', 'city', 'country', 'tax_number', 'vat_id',
        'currency', 'timezone', 'check_in_time', 'check_out_time', 'logo_path'];
    $offset = 0;
    foreach ($fields as $field) {
        $label = e(trans('pms.house.fields.'.$field, [], 'de'));
        // Nur sichtbarer Beschriftungstext (zwischen Tags), nicht Attribute oder Livewire-Snapshot.
        $found = preg_match('/>\s*'.preg_quote($label, '/').'\s*</u', $html, $match, PREG_OFFSET_CAPTURE, $offset);
        expect($found)->toBe(1, "Label „{$label}“ fehlt oder steht in falscher Reihenfolge");
        $offset = $match[0][1] + 1;
    }
});

it('keeps custom validation keys and attributes in parity', function (string $section) {
    $de = Arr::dot((require lang_path('de/validation.php'))[$section]);
    $en = Arr::dot((require lang_path('en/validation.php'))[$section]);

    expect(array_keys($en))->toEqualCanonicalizing(array_keys($de));
    foreach ($de as $key => $text) {
        preg_match_all('/:[a-z_]+/', $text, $dePlaceholders);
        preg_match_all('/:[a-z_]+/', $en[$key], $enPlaceholders);
        expect($enPlaceholders[0])->toEqualCanonicalizing($dePlaceholders[0], "Platzhalter bei {$key}");
    }
})->with(['custom', 'attributes']);

it('has no literal UI text in app and views', function () {
    foreach (sourcesIn('app', 'resources/views') as $path => $source) {
        if (str_contains($path, 'resources/views/vendor/')) {
            continue;
        }
        foreach (["'Haus anlegen'", "'Benutzer anlegen'", '>Abmelden<', "'Häuser'"] as $literal) {
            expect(str_contains($source, $literal))->toBeFalse("{$literal} in {$path}");
        }
    }
});

it('labels both buttons of every confirmation modal', function () {
    $confirmations = 0;
    foreach (sourcesIn('app/Filament') as $path => $source) {
        $count = substr_count($source, 'requiresConfirmation(');
        $confirmations += $count;
        expect(substr_count($source, 'modalSubmitActionLabel('))->toBe($count, $path)
            ->and(substr_count($source, 'modalCancelActionLabel('))->toBe($count, $path);
    }

    expect($confirmations)->toBeGreaterThan(0);
});

it('writes data only through actions, never directly in Filament classes', function () {
    foreach (sourcesIn('app/Filament') as $path => $source) {
        // `$this->save(` ist der Seitenaufruf von Filament, der in eine Action führt.
        $source = str_replace('$this->save(', '', $source);
        foreach (['->save(', '::create(', '->update(', '->delete(', '->sync(', 'hasRole(', 'DB::'] as $needle) {
            expect(str_contains($source, $needle))->toBeFalse("{$needle} in {$path}");
        }
    }
});

it('has no unescaped output in own views', function () {
    foreach (sourcesIn('resources/views/filament', 'resources/views/errors') as $path => $source) {
        expect(str_contains($source, '{!!'))->toBeFalse($path);
    }
});
