<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\UpdateUnit as UpdateUnitAction;
use App\Http\Resources\V1\UnitResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Changes label or active state of one bed. Only the sent fields change.')]
class UpdateUnit extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->required(),
            'label' => $schema->string(),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, UpdateUnitAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = (int) $request->validate(['id' => ['required', 'integer']])['id'];
        $unit = $action->handle($request->user(), $houseId, $id, Arr::only($request->all(), ['label', 'is_active']));

        return Response::structured(['data' => (new UnitResource($unit))->resolve()]);
    }
}
