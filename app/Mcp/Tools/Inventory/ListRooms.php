<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\ListRooms as ListRoomsAction;
use App\Http\Resources\V1\RoomResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists the rooms of one house including their units.')]
class ListRooms extends ListInventoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'page' => $schema->integer()->description('Page number, starting at 1.'),
        ];
    }

    protected function execute(Request $request, ListRoomsAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);

        return $this->page($request, $action->query($request->user(), $houseId)->with('units')->orderBy('number'), RoomResource::class);
    }
}
