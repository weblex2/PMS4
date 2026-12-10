<?php

namespace App\Mcp\Tools\I18n;

use App\Actions\I18n\SaveLanguage as SaveLanguageAction;
use App\Http\Resources\V1\LanguageResource;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates a language, or changes the one given by id (needs translations.manage). With id only the sent fields change; the code is fixed. Languages are never deleted, only deactivated.')]
class SaveLanguage extends PmsTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Omit to create a new language.'),
            'code' => $schema->string()->description('e.g. fr or pt_BR, required when creating.'),
            'name' => $schema->string(),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, SaveLanguageAction $save): ResponseFactory
    {
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $language = $save->handle($request->user(), Arr::except($request->all(), 'id'), $id === null ? null : (int) $id);

        return Response::structured(['data' => (new LanguageResource($language))->resolve()]);
    }
}
