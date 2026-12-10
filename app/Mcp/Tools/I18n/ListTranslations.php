<?php

namespace App\Mcp\Tools\I18n;

use App\Actions\I18n\ListTranslations as ListTranslationsAction;
use App\Http\Resources\V1\TranslationResource;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists the user interface texts with file value, saved value and status per active language (needs the right translations.manage).')]
class ListTranslations extends PmsTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Searches keys and texts, case-insensitive.'),
            'missing' => $schema->string()->description('Language code: only keys without text in this language.'),
            'page' => $schema->integer()->description('Page number, starting at 1 (50 per page).'),
        ];
    }

    protected function execute(Request $request, ListTranslationsAction $list): ResponseFactory
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:191'],
            'missing' => ['nullable', 'string', 'max:5'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $entries = $list->handle($request->user(), array_intersect_key($filters, array_flip(['search', 'missing'])));
        $page = (int) ($filters['page'] ?? 1);
        $perPage = 50;

        return Response::structured([
            'data' => TranslationResource::collection(array_slice($entries, ($page - 1) * $perPage, $perPage))->resolve(),
            'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil(count($entries) / $perPage)), 'total' => count($entries)],
        ]);
    }
}
