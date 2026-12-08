<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\ListUnits as ListUnitsAction;
use App\Http\Resources\V1\UnitResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists the bookable units (rooms and beds) of one house.')]
class ListUnits extends ListInventoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'page' => $schema->integer()->description('Page number, starting at 1.'),
        ];
    }

    protected function execute(Request $request, ListUnitsAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);

        return $this->page($request, $action->query($request->user(), $houseId)->orderBy('room_id')->orderBy('id'), UnitResource::class);
    }
}
