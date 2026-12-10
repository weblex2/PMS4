<?php

namespace App\Support\I18n;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Aktive Sprachen (I18N-04), gecacht und ausfallsicher: bei DB-/Cache-Fehler gelten de und en. */
class Languages
{
    private const CACHE_KEY = 'i18n.languages';

    private const FALLBACK = [['code' => 'de', 'name' => 'Deutsch'], ['code' => 'en', 'name' => 'English']];

    private static bool $warned = false;

    /** @return list<string> immer mit de an erster Stelle */
    public static function activeCodes(): array
    {
        return array_keys(self::active());
    }

    /** @return array<string, string> code => Bezeichnung (Sprachdatei pms.locale.<code>, sonst languages.name) */
    public static function active(): array
    {
        $out = ['de' => null];
        foreach (app(static::class)->rows() as $row) {
            $out[$row['code']] = $row['name'];
        }

        foreach ($out as $code => $name) {
            $out[$code] = Lang::has("pms.locale.{$code}") ? __("pms.locale.{$code}") : ($name ?? $code);
        }

        return $out;
    }

    public static function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Cache weg: beim nächsten Lesen greift ohnehin der Fallback bzw. die DB.
        }
    }

    /** @return list<array{code: string, name: string}> */
    public function rows(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => $this->fetch());
        } catch (Throwable $e) {
            if (! self::$warned) {
                self::$warned = true;
                Log::warning('languages unavailable', ['error' => $e->getMessage()]);
            }

            return self::FALLBACK;
        }
    }

    /** @return list<array{code: string, name: string}> */
    protected function fetch(): array
    {
        return DB::table('languages')->where('is_active', true)->orderBy('id')->get(['code', 'name'])
            ->map(fn ($row) => ['code' => $row->code, 'name' => $row->name])
            ->all();
    }
}
