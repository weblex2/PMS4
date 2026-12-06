<?php

function i18nFlatten(array $items, string $prefix = ''): array
{
    $out = [];
    foreach ($items as $key => $value) {
        $full = $prefix === '' ? (string) $key : $prefix.'.'.$key;
        if (is_array($value)) {
            $out += i18nFlatten($value, $full);
        } else {
            $out[$full] = $value;
        }
    }

    return $out;
}

function i18nPlaceholders(string $text): array
{
    preg_match_all('/:([a-z_]+)/', $text, $matches);
    $found = $matches[1];
    sort($found);

    return $found;
}

it('has identical keys in de and en', function () {
    $de = i18nFlatten(require base_path('lang/de/pms.php'));
    $en = i18nFlatten(require base_path('lang/en/pms.php'));

    expect(array_keys($de))->toEqualCanonicalizing(array_keys($en));
});

it('has no empty values', function () {
    foreach (['de', 'en'] as $locale) {
        foreach (i18nFlatten(require base_path("lang/{$locale}/pms.php")) as $key => $value) {
            expect(is_string($value) && trim($value) !== '')->toBeTrue("{$locale}: {$key}");
        }
    }
});

it('uses the same placeholders in both languages', function () {
    $de = i18nFlatten(require base_path('lang/de/pms.php'));
    $en = i18nFlatten(require base_path('lang/en/pms.php'));

    foreach ($de as $key => $value) {
        if ($key === 'common.time') {
            continue; // en: ':time' / de: ':time Uhr' – gleiche Platzhalter, nur zur Klarheit ausgenommen
        }
        expect(i18nPlaceholders($value))->toBe(i18nPlaceholders($en[$key] ?? ''), $key);
    }
});

it('never uses generic button labels', function () {
    foreach (['de', 'en'] as $locale) {
        foreach (i18nFlatten(require base_path("lang/{$locale}/pms.php")) as $key => $value) {
            expect(in_array($value, ['Speichern', 'Abbrechen', 'OK', 'Save', 'Cancel'], true))
                ->toBeFalse("{$locale}: {$key}");
        }
    }
});
