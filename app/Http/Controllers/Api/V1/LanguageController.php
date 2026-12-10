<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\I18n\ListLanguages;
use App\Actions\I18n\SaveLanguage;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LanguageResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Sprachen (global, ohne X-House-Id). Lesen darf jeder aktive Benutzer, Schreiben nur mit translations.manage. */
class LanguageController extends Controller
{
    public function index(Request $request, ListLanguages $list): AnonymousResourceCollection
    {
        return LanguageResource::collection($list->handle($request->user()));
    }

    #[BodyParameter('code', description: 'e.g. fr or pt_BR', type: 'string', required: true)]
    #[BodyParameter('name', type: 'string', required: true)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, SaveLanguage $save): LanguageResource
    {
        return new LanguageResource($save->handle($request->user(), $request->all()));
    }

    #[BodyParameter('name', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, SaveLanguage $save, int $id): LanguageResource
    {
        return new LanguageResource($save->handle($request->user(), $request->all(), $id));
    }
}
