<?php

namespace App\Actions\I18n;

use App\Models\Language;
use App\Models\User;
use App\Support\I18n\Languages;
use App\Support\Rights\GlobalPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Sprache anlegen oder ändern (D-02). Kein Löschen, nur is_active; de bleibt immer aktiv. */
final class SaveLanguage
{
    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel); code ist fest.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data, ?int $id = null): Language
    {
        GlobalPermission::authorize($actor, 'translations.manage');

        $language = $id === null ? new Language : Language::query()->findOrFail($id);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);

        if ($id !== null && array_key_exists('code', $data) && $data['code'] !== $language->code) {
            throw ValidationException::withMessages(['code' => __('pms.languages.errors.code_fixed')]);
        }
        if ($id !== null) {
            unset($data['code']);
        }

        $present = $id === null ? ['required'] : ['sometimes', 'required'];
        $validated = Validator::make($data, [
            'code' => [...$present, 'string', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/', Rule::unique(Language::class, 'code')],
            'name' => [...$present, 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'code.regex' => __('pms.languages.errors.code_format'),
        ], __('pms.languages.fields'))->validate();

        if ($language->code === 'de' && array_key_exists('is_active', $validated) && ! $validated['is_active']) {
            throw ValidationException::withMessages(['is_active' => __('pms.languages.errors.de_required')]);
        }

        DB::transaction(function () use ($language, $validated) {
            $language->fill($validated)->save();

            DB::afterCommit(fn () => Languages::forget());
        });

        return $language->refresh();
    }
}
