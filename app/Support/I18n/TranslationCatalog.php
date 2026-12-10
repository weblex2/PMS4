<?php

namespace App\Support\I18n;

use App\Models\Translation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * Katalog der pflegbaren Schlüssel (I18N-05): Vereinigung der Blatt-Schlüssel aller Datei-Sprachen und der DB-Zeilen.
 * Namespace `*` = lang/<locale>/*.php, sonst die Override-Gruppen unter lang/vendor/<ns>/<locale>.
 */
final class TranslationCatalog
{
    /**
     * @param  list<string>  $locales
     * @return list<array{namespace: string, group: string, key: string, values: array<string, array{file: ?string, db: ?string, effective: ?string, status: 'file'|'db'|'missing'}>}>
     */
    public static function entries(array $locales): array
    {
        $files = self::files();
        $db = [];
        $keys = [];

        foreach ($files as $ns => $groups) {
            foreach ($groups as $group => $byLocale) {
                foreach ($byLocale as $values) {
                    foreach (array_keys($values) as $key) {
                        $keys[$ns][$group][$key] = true;
                    }
                }
            }
        }

        foreach (Translation::query()->get(['namespace', 'group', 'key', 'locale', 'value']) as $row) {
            $db[$row->namespace][$row->group][$row->locale][$row->key] = $row->value;
            $keys[$row->namespace][$row->group][$row->key] = true;
        }

        uksort($keys, fn ($a, $b) => [$a !== '*', $a] <=> [$b !== '*', $b]);
        $entries = [];

        foreach ($keys as $ns => $groups) {
            ksort($groups);
            foreach ($groups as $group => $groupKeys) {
                foreach (array_keys($groupKeys) as $key) {
                    $values = [];
                    foreach ($locales as $locale) {
                        $file = $files[$ns][$group][$locale][$key] ?? null;
                        $value = $db[$ns][$group][$locale][$key] ?? null;
                        $values[$locale] = [
                            'file' => $file,
                            'db' => $value,
                            'effective' => $value ?? $file,
                            'status' => $value !== null ? 'db' : ($file !== null ? 'file' : 'missing'),
                        ];
                    }
                    $entries[] = ['namespace' => $ns, 'group' => $group, 'key' => (string) $key, 'values' => $values];
                }
            }
        }

        return $entries;
    }

    public static function fileValue(string $namespace, string $group, string $key, string $locale): ?string
    {
        return self::files()[$namespace][$group][$locale][$key] ?? null;
    }

    public static function exists(string $namespace, string $group, string $key): bool
    {
        foreach (self::files()[$namespace][$group] ?? [] as $values) {
            if (array_key_exists($key, $values)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, array<string, array<string, array<string, string>>>> [ns][group][locale][key] = Dateiwert */
    private static function files(): array
    {
        $out = [];
        $base = lang_path();

        foreach (File::directories($base) as $dir) {
            $locale = basename($dir);
            if ($locale === 'vendor') {
                continue;
            }
            foreach (File::files($dir) as $file) {
                if ($file->getExtension() === 'php') {
                    $out['*'][$file->getFilenameWithoutExtension()][$locale] = self::leaves($file->getPathname());
                }
            }
        }

        foreach (File::isDirectory("{$base}/vendor") ? File::directories("{$base}/vendor") : [] as $nsDir) {
            foreach (File::directories($nsDir) as $localeDir) {
                foreach (File::allFiles($localeDir) as $file) {
                    if ($file->getExtension() === 'php') {
                        $group = str_replace('\\', '/', substr($file->getRelativePathname(), 0, -4));
                        $out[basename($nsDir)][$group][basename($localeDir)] = self::leaves($file->getPathname());
                    }
                }
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private static function leaves(string $path): array
    {
        $data = require $path;

        return is_array($data) ? array_filter(Arr::dot($data), 'is_string') : [];
    }
}
