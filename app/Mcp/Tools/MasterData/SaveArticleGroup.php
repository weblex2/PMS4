<?php

namespace App\Mcp\Tools\MasterData;

use App\Actions\MasterData\SaveArticleGroup as SaveArticleGroupAction;
use App\Http\Resources\V1\ArticleGroupResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates an article group of one house, or changes the one given by id. With id only the sent fields change.')]
class SaveArticleGroup extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Omit to create a new entry.'),
            'name_de' => $schema->string()->description('German name, required when creating.'),
            'name_en' => $schema->string()->description('English name, required when creating.'),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, SaveArticleGroupAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $data = Arr::only($request->all(), ['name_de', 'name_en', 'is_active']);

        $model = $action->handle($request->user(), $houseId, $data, $id === null ? null : (int) $id);

        return Response::structured(['data' => (new ArticleGroupResource($model))->resolve()]);
    }
}
