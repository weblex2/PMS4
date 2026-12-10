<?php

namespace App\Http\Resources\V1;

use App\Models\Translation;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ein Katalog-Eintrag (Format aus TranslationCatalog::entries):
 * {namespace, group, key, values: {<locale>: {file, db, effective, status}}}.
 */
class TranslationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'namespace' => $this->resource['namespace'],
            'group' => $this->resource['group'],
            'key' => $this->resource['key'],
            'values' => $this->resource['values'],
        ];
    }

    /** Eintrag eines Schlüssels für eine Sprache, nach Speichern oder Zurücksetzen. */
    public static function forKey(string $namespace, string $group, string $key, string $locale): self
    {
        $file = TranslationCatalog::fileValue($namespace, $group, $key, $locale);
        $db = Translation::query()->where('namespace', $namespace)->where('group', $group)
            ->where('key', $key)->where('locale', $locale)->value('value');

        return new self(['namespace' => $namespace, 'group' => $group, 'key' => $key, 'values' => [$locale => [
            'file' => $file,
            'db' => $db,
            'effective' => $db ?? $file,
            'status' => $db !== null ? 'db' : ($file !== null ? 'file' : 'missing'),
        ]]]);
    }
}
