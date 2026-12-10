<?php

namespace App\Actions\I18n;

use App\Models\Translation;
use App\Models\User;
use App\Support\I18n\TranslationCatalog;
use App\Support\I18n\TranslationOverrides;
use App\Support\Rights\GlobalPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Legt einen Override an oder ändert ihn (I18N-03). Leerer Text = auf Dateiwert zurücksetzen. */
final class SaveTranslation
{
    public function __construct(
        private readonly TranslationOverrides $overrides,
        private readonly ResetTranslation $reset,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function handle(User $actor, array $data): ?Translation
    {
        GlobalPermission::authorize($actor, 'translations.manage');

        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data + ['namespace' => '*']);

        $v = Validator::make($data, [
            'namespace' => ['required', 'string', 'max:64'],
            'group' => ['required', 'string', 'max:128'],
            'key' => ['required', 'string', 'max:191'],
            'locale' => ['required', 'string', Rule::exists('languages', 'code')],
            'value' => ['nullable', 'string', 'max:2000'],
        ], [], __('pms.translations.fields'))->validate();

        if (! TranslationCatalog::exists($v['namespace'], $v['group'], $v['key'])) {
            throw ValidationException::withMessages(['key' => __('pms.translations.errors.unknown_key')]);
        }

        if (($v['value'] ?? '') === '') {
            $this->reset->handle($actor, $v);

            return null;
        }

        $this->checkValue($v['value'], $this->reference($v['namespace'], $v['group'], $v['key'], $v['locale']));

        $row = DB::transaction(function () use ($v) {
            $row = Translation::query()->firstOrNew(array_intersect_key($v, array_flip(['namespace', 'group', 'key', 'locale'])));
            $row->value = $v['value'];
            $row->save();

            DB::afterCommit(fn () => $this->overrides->forget($v['locale']));

            return $row;
        });

        return $row;
    }

    /** Referenz: Dateiwert derselben Sprache, sonst Deutsch, sonst irgendeine Datei-Sprache. */
    private function reference(string $ns, string $group, string $key, string $locale): string
    {
        foreach ([$locale, 'de', 'en'] as $candidate) {
            $value = TranslationCatalog::fileValue($ns, $group, $key, $candidate);
            if ($value !== null) {
                return $value;
            }
        }

        // Schlüssel nur in einer weiteren Datei-Sprache: ohne Referenz keine Platzhalter erlaubt.
        return '';
    }

    private function checkValue(string $value, string $reference): void
    {
        if (strip_tags($value) !== $value) {
            throw ValidationException::withMessages(['value' => __('pms.translations.errors.html')]);
        }

        $expected = self::placeholders($reference);
        if (self::placeholders($value) !== $expected) {
            throw ValidationException::withMessages(['value' => $expected === []
                ? __('pms.translations.errors.no_placeholders', ['example' => ':name'])
                : __('pms.translations.errors.placeholders', ['placeholders' => implode(', ', array_map(fn ($p) => ":{$p}", $expected))]),
            ]);
        }

        $parts = substr_count($reference, '|') + 1;
        if (substr_count($value, '|') + 1 !== $parts) {
            throw ValidationException::withMessages(['value' => __('pms.translations.errors.plural', ['count' => $parts])]);
        }
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/:([A-Za-z_]+)/', $text, $m);
        $names = array_values(array_unique(array_map('strtolower', $m[1])));
        sort($names);

        return $names;
    }
}
