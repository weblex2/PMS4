<?php

namespace App\Mcp\Tools\Inventory;

use App\Actions\Inventory\ListRoomTypes as ListRoomTypesAction;
use App\Http\Resources\V1\RoomTypeResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists the room types of one house.')]
class ListRoomTypes extends ListInventoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'page' => $schema->integer()->description('Page number, starting at 1.'),
        ];
    }

    protected function execute(Request $request, ListRoomTypesAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);

        return $this->page($request, $action->query($request->user(), $houseId)->with('amenities')->orderBy('code'), RoomTypeResource::class);
    }
}
