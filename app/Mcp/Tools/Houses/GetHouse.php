<?php

namespace App\Mcp\Tools\Houses;

use App\Actions\Houses\VisibleHouses;
use App\Http\Resources\V1\HouseResource;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Returns the master data of one house.')]
class GetHouse extends PmsTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function execute(Request $request, VisibleHouses $houses): ResponseFactory
    {
        $id = (int) $request->validate(['id' => ['required', 'integer']])['id'];

        return Response::structured(['data' => (new HouseResource($houses->find($request->user(), $id)))->resolve()]);
    }
}
