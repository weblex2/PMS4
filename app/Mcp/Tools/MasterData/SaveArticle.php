<?php

namespace App\Mcp\Tools\MasterData;

use App\Actions\MasterData\SaveArticle as SaveArticleAction;
use App\Http\Resources\V1\ArticleResource;
use App\Mcp\Tools\HouseTool;
use App\Support\MasterData\ArticleUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates an article of one house, or changes the one given by id. With id only the sent fields change.')]
class SaveArticle extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Omit to create a new entry.'),
            'name_de' => $schema->string()->description('German name, required when creating.'),
            'name_en' => $schema->string()->description('English name, required when creating.'),
            'article_group_id' => $schema->integer()->description('Active article group of this house, required when creating.'),
            'unit' => $schema->string()->enum(ArticleUnit::class)->description('Required when creating.'),
            'tax_rate_id' => $schema->integer()->description('Active tax rate of this house, required when creating.'),
            'revenue_account' => $schema->string()->description('Free text, max 20 characters.'),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, SaveArticleAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $data = Arr::only($request->all(), ['name_de', 'name_en', 'article_group_id', 'unit', 'tax_rate_id', 'revenue_account', 'is_active']);

        $model = $action->handle($request->user(), $houseId, $data, $id === null ? null : (int) $id);

        return Response::structured(['data' => (new ArticleResource($model))->resolve()]);
    }
}
