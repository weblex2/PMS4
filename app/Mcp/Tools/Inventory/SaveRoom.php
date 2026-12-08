<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\SaveRoom as SaveRoomAction;
use App\Http\Resources\V1\RoomResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates a room of one house, or changes the one given by id. With id only the sent fields change.')]
class SaveRoom extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Omit to create a new record.'),
            'number' => $schema->string()->description('Required when creating.'),
            'floor' => $schema->integer()->nullable(),
            'room_type_id' => $schema->integer()->description('Active room type, required when creating.'),
            'gender' => $schema->string()->enum(['mixed', 'female', 'male']),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, SaveRoomAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $data = Arr::only($request->all(), ['number', 'floor', 'room_type_id', 'gender', 'is_active']);

        $model = $action->handle($request->user(), $houseId, $data, $id === null ? null : (int) $id);

        return Response::structured(['data' => (new RoomResource($model))->resolve()]);
    }
}
