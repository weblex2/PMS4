<?php

namespace App\Mcp\Tools\MasterData;

use App\Actions\MasterData\SaveMealType as SaveMealTypeAction;
use App\Http\Resources\V1\MealTypeResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates a meal type of one house, or changes the one given by id. With id only the sent fields change.')]
class SaveMealType extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Omit to create a new entry.'),
            'code' => $schema->string()->description('Short unique code, required when creating.'),
            'name_de' => $schema->string()->description('German name, required when creating.'),
            'name_en' => $schema->string()->description('English name, required when creating.'),
            'component_ids' => $schema->array()->items($schema->integer())->description('Meal types this one consists of (one level only). Empty array removes all.'),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, SaveMealTypeAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $data = Arr::only($request->all(), ['code', 'name_de', 'name_en', 'component_ids', 'is_active']);

        $model = $action->handle($request->user(), $houseId, $data, $id === null ? null : (int) $id);

        return Response::structured(['data' => (new MealTypeResource($model))->resolve()]);
    }
}
