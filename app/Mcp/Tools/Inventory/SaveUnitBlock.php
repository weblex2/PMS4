<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\SaveUnitBlock as SaveUnitBlockAction;
use App\Http\Resources\V1\UnitBlockResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates (without id) or changes (with id) a block of one unit. With id only the sent fields change. ends_on is exclusive: from the 10th to the 12th blocks the nights of the 10th and 11th.')]
class SaveUnitBlock extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Omit to create a new block.'),
            'unit_id' => $schema->integer(),
            'kind' => $schema->string()->enum(['defective', 'out_of_service']),
            'starts_on' => $schema->string()->description('First blocked night, YYYY-MM-DD.'),
            'ends_on' => $schema->string()->description('Exclusive end, YYYY-MM-DD: free again on this day.'),
            'reason' => $schema->string()->description('Free text, max 500 characters.'),
        ];
    }

    protected function execute(Request $request, SaveUnitBlockAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = $request->validate(['id' => ['nullable', 'integer']])['id'] ?? null;
        $block = $action->handle(
            $request->user(), $houseId,
            Arr::only($request->all(), ['unit_id', 'kind', 'starts_on', 'ends_on', 'reason']),
            $id === null ? null : (int) $id,
        );

        return Response::structured(['data' => (new UnitBlockResource($block))->resolve()]);
    }
}
