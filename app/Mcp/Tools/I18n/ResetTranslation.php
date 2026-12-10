<?php

namespace App\Mcp\Tools\I18n;

use App\Actions\I18n\ResetTranslation as ResetTranslationAction;
use App\Http\Resources\V1\TranslationResource;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Resets the text of one key in one language to the file value (needs translations.manage).')]
class ResetTranslation extends PmsTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'namespace' => $schema->string()->description('Default "*".'),
            'group' => $schema->string()->required(),
            'key' => $schema->string()->required(),
            'locale' => $schema->string()->required(),
        ];
    }

    protected function execute(Request $request, ResetTranslationAction $reset): ResponseFactory
    {
        $reset->handle($request->user(), $request->all());

        return Response::structured(['data' => TranslationResource::forKey(
            (string) $request->get('namespace', '*'), (string) $request->get('group'), (string) $request->get('key'), (string) $request->get('locale'),
        )->resolve()]);
    }
}
