<?php

namespace App\Mcp\Tools\I18n;

use App\Actions\I18n\SaveTranslation;
use App\Http\Resources\V1\TranslationResource;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Sets the text of one key in one language (needs translations.manage). Placeholders like :name must stay. An empty value resets to the file value.')]
class SetTranslation extends PmsTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'namespace' => $schema->string()->description('Default "*" (lang/<locale>/*.php), else e.g. filament-panels.'),
            'group' => $schema->string()->required()->description('File, e.g. pms or auth/pages/login.'),
            'key' => $schema->string()->required()->description('Dotted key, e.g. nav.houses.'),
            'locale' => $schema->string()->required(),
            'value' => $schema->string()->required(),
        ];
    }

    protected function execute(Request $request, SaveTranslation $save): ResponseFactory
    {
        $save->handle($request->user(), $request->all());

        return Response::structured(['data' => TranslationResource::forKey(
            (string) $request->get('namespace', '*'), (string) $request->get('group'), (string) $request->get('key'), (string) $request->get('locale'),
        )->resolve()]);
    }
}
