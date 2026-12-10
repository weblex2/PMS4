<?php

namespace App\Support\I18n;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DB-Overrides der Übersetzungen je Sprache (I18N-03), gecacht und ausfallsicher.
 * Ergebnis: [namespace][group][key] = value, Schlüssel flach mit Punkten.
 */
class TranslationOverrides
{
    private static bool $warned = false;

    public function forLocale(string $locale): array
    {
        if (! preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $locale)) {
            return [];
        }

        try {
            return Cache::rememberForever("i18n.overrides.{$locale}", fn () => $this->fetch($locale));
        } catch (Throwable $e) {
            if (! self::$warned) {
                self::$warned = true;
                Log::warning('translations overlay unavailable', ['locale' => $locale, 'error' => $e->getMessage()]);
            }

            return [];
        }
    }

    public function forget(string $locale): void
    {
        Cache::forget("i18n.overrides.{$locale}");
        app('translator')->setLoaded([]);
    }

    /** Nur für Tests: Log-Sperre zurücksetzen. */
    public static function resetWarning(): void
    {
        self::$warned = false;
    }

    protected function fetch(string $locale): array
    {
        $out = [];

        foreach (DB::table('translations')->where('locale', $locale)->get(['namespace', 'group', 'key', 'value']) as $row) {
            $out[$row->namespace][$row->group][$row->key] = $row->value;
        }

        return $out;
    }
}
