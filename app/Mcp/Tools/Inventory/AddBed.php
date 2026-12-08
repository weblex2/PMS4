<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\AddBed as AddBedAction;
use App\Http\Resources\V1\UnitResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Adds one bed to a dormitory room.')]
class AddBed extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'room_id' => $schema->integer()->required(),
            'label' => $schema->string()->required(),
        ];
    }

    protected function execute(Request $request, AddBedAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $roomId = (int) $request->validate(['room_id' => ['required', 'integer']])['room_id'];
        $unit = $action->handle($request->user(), $houseId, $roomId, Arr::only($request->all(), ['label']));

        return Response::structured(['data' => (new UnitResource($unit))->resolve()]);
    }
}
