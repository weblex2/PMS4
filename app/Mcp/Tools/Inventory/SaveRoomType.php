<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\SaveRoomType as SaveRoomTypeAction;
use App\Http\Resources\V1\RoomTypeResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates a room type of one house, or changes the one given by id. With id only the sent fields change.')]
class SaveRoomType extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Omit to create a new record.'),
            'code' => $schema->string()->description('Required when creating.'),
            'name_de' => $schema->string()->description('German name, required when creating.'),
            'name_en' => $schema->string()->description('English name, required when creating.'),
            'max_occupancy' => $schema->integer()->description('Required when creating.'),
            'is_dorm' => $schema->boolean(),
            'is_active' => $schema->boolean(),
            'amenity_ids' => $schema->array()->items($schema->integer())->description('Replaces the amenities; omit to keep them.'),
        ];
    }

    protected function execute(Request $request, SaveRoomTypeAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $data = Arr::only($request->all(), ['code', 'name_de', 'name_en', 'max_occupancy', 'is_dorm', 'is_active', 'amenity_ids']);

        $model = $action->handle($request->user(), $houseId, $data, $id === null ? null : (int) $id);

        return Response::structured(['data' => (new RoomTypeResource($model))->resolve()]);
    }
}
