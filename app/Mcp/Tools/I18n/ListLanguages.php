<?php

namespace App\Mcp\Tools\I18n;

use App\Actions\I18n\ListLanguages as ListLanguagesAction;
use App\Http\Resources\V1\LanguageResource;
use App\Mcp\Tools\PmsTool;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists all languages, active and inactive.')]
class ListLanguages extends PmsTool
{
    protected function execute(Request $request, ListLanguagesAction $list): ResponseFactory
    {
        return Response::structured(['data' => LanguageResource::collection($list->handle($request->user()))->resolve()]);
    }
}
