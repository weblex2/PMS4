<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\I18n\ListTranslations;
use App\Actions\I18n\ResetTranslation;
use App\Actions\I18n\SaveTranslation;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TranslationResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Oberflächentexte (global, ohne X-House-Id). Rechte und Validierung liegen in den Actions.
 * Schlüssel stehen im Body, weil Gruppen "/" und Schlüssel Punkte enthalten.
 */
class TranslationController extends Controller
{
    #[QueryParameter('search', type: 'string', required: false)]
    #[QueryParameter('missing', description: 'Language code: only keys without text in this language.', type: 'string', required: false)]
    #[QueryParameter('page', type: 'integer', required: false)]
    public function index(Request $request, ListTranslations $list): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:191'],
            'missing' => ['nullable', 'string', 'max:5'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $entries = $list->handle($request->user(), array_intersect_key($filters, array_flip(['search', 'missing'])));
        $page = (int) ($filters['page'] ?? 1);
        $perPage = 50;

        return TranslationResource::collection(new LengthAwarePaginator(
            array_slice($entries, ($page - 1) * $perPage, $perPage), count($entries), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()],
        ));
    }

    #[BodyParameter('namespace', description: 'Default "*" (lang/<locale>/*.php).', type: 'string', required: false)]
    #[BodyParameter('group', type: 'string', required: true)]
    #[BodyParameter('key', type: 'string', required: true)]
    #[BodyParameter('locale', type: 'string', required: true)]
    #[BodyParameter('value', description: 'Empty resets to the file value.', type: 'string', required: true)]
    public function update(Request $request, SaveTranslation $save): TranslationResource
    {
        $save->handle($request->user(), $request->all());

        return $this->entry($request);
    }

    #[BodyParameter('namespace', type: 'string', required: false)]
    #[BodyParameter('group', type: 'string', required: true)]
    #[BodyParameter('key', type: 'string', required: true)]
    #[BodyParameter('locale', type: 'string', required: true)]
    public function reset(Request $request, ResetTranslation $reset): TranslationResource
    {
        $reset->handle($request->user(), $request->all());

        return $this->entry($request);
    }

    private function entry(Request $request): TranslationResource
    {
        return TranslationResource::forKey(
            (string) $request->input('namespace', '*'), (string) $request->input('group'),
            (string) $request->input('key'), (string) $request->input('locale'),
        );
    }
}
