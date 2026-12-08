<?php

namespace App\Mcp\Tools\Houses;

use App\Actions\Houses\SetHouseActive as SetHouseActiveAction;
use App\Actions\Houses\VisibleHouses;
use App\Http\Resources\V1\HouseResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Activates or deactivates a house (admins only).')]
class SetHouseActive extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'active' => $schema->boolean()->required(),
        ];
    }

    protected function execute(Request $request, VisibleHouses $houses, SetHouseActiveAction $setActive): ResponseFactory
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'active' => ['required', 'boolean']]);
        $house = $houses->find($request->user(), (int) $data['id']);

        return Response::structured(['data' => (new HouseResource($setActive->handle($request->user(), $house, (bool) $data['active'])))->resolve()]);
    }
}
