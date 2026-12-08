<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\ListUnitBlocks as ListUnitBlocksAction;
use App\Http\Resources\V1\UnitBlockResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists the unit blocks of one house. A block covers the nights from starts_on; ends_on is exclusive (free again on that day).')]
class ListUnitBlocks extends ListInventoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'page' => $schema->integer()->description('Page number, starting at 1.'),
        ];
    }

    protected function execute(Request $request, ListUnitBlocksAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);

        return $this->page($request, $action->query($request->user(), $houseId)->orderBy('starts_on')->orderBy('id'), UnitBlockResource::class);
    }
}
