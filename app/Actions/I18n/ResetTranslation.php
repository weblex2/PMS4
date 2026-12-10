<?php

namespace App\Actions\I18n;

use App\Models\Translation;
use App\Models\User;
use App\Support\I18n\TranslationOverrides;
use App\Support\Rights\GlobalPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Entfernt einen Override, danach gilt wieder der Dateiwert. Ohne Zeile kein Fehler. */
final class ResetTranslation
{
    public function __construct(private readonly TranslationOverrides $overrides) {}

    /** @param  array<string, mixed>  $data */
    public function handle(User $actor, array $data): void
    {
        GlobalPermission::authorize($actor, 'translations.manage');

        $v = Validator::make($data + ['namespace' => '*'], [
            'namespace' => ['required', 'string', 'max:64'],
            'group' => ['required', 'string', 'max:128'],
            'key' => ['required', 'string', 'max:191'],
            'locale' => ['required', 'string', 'max:5'],
        ], [], __('pms.translations.fields'))->validate();

        DB::transaction(function () use ($v) {
            // Model-Delete statt Query-Delete: nur so entsteht der Audit-Eintrag.
            Translation::query()
                ->where('namespace', $v['namespace'])
                ->where('group', $v['group'])
                ->where('key', $v['key'])
                ->where('locale', $v['locale'])
                ->first()
                ?->delete();

            DB::afterCommit(fn () => $this->overrides->forget($v['locale']));
        });
    }
}
