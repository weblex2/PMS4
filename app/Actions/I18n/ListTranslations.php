<?php

namespace App\Actions\I18n;

use App\Models\Language;
use App\Models\User;
use App\Support\I18n\TranslationCatalog;
use App\Support\Rights\GlobalPermission;

/** Liste für Oberfläche, REST und MCP (I18N-05). */
final class ListTranslations
{
    /**
     * Filter: search (Schlüssel und Werte, ohne Groß/klein), missing (Sprachcode), locales (Default: aktive Sprachen).
     *
     * @param  array{search?: ?string, missing?: ?string, locales?: ?list<string>}  $filters
     * @return list<array<string, mixed>>
     */
    public function handle(User $actor, array $filters = []): array
    {
        GlobalPermission::authorize($actor, 'translations.manage');

        $locales = $filters['locales'] ?? $this->activeLocales();
        $missing = $filters['missing'] ?? null;
        if ($missing !== null && $missing !== '' && ! in_array($missing, $locales, true)) {
            $locales[] = $missing;
        }
        $search = trim((string) ($filters['search'] ?? ''));

        return array_values(array_filter(
            TranslationCatalog::entries(array_values($locales)),
            function (array $e) use ($missing, $search) {
                if ($missing && $e['values'][$missing]['status'] !== 'missing') {
                    return false;
                }

                return $search === '' || $this->matches($e, $search);
            },
        ));
    }

    private function matches(array $entry, string $search): bool
    {
        $haystack = [$entry['group'].'.'.$entry['key'], $entry['namespace'].'::'.$entry['group'].'.'.$entry['key']];
        foreach ($entry['values'] as $value) {
            $haystack[] = $value['file'];
            $haystack[] = $value['db'];
        }

        foreach ($haystack as $text) {
            if ($text !== null && mb_stripos($text, $search) !== false) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function activeLocales(): array
    {
        return Language::query()->where('is_active', true)->orderBy('code')->pluck('code')->all();
    }
}
