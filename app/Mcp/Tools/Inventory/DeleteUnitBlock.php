<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\DeleteUnitBlock as DeleteUnitBlockAction;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lifts (deletes) one unit block.')]
class DeleteUnitBlock extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->required(),
        ];
    }

    protected function execute(Request $request, DeleteUnitBlockAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = (int) $request->validate(['id' => ['required', 'integer']])['id'];
        $action->handle($request->user(), $houseId, $id);

        return Response::structured(['data' => ['id' => $id, 'deleted' => true]]);
    }
}
