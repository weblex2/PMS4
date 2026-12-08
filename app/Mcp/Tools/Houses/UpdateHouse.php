<?php

namespace App\Mcp\Tools\Houses;

use App\Actions\Houses\RemoteHouseInput;
use App\Actions\Houses\UpdateHouse as UpdateHouseAction;
use App\Actions\Houses\VisibleHouses;
use App\Http\Resources\V1\HouseResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Changes the sent fields of a house (admins only). The logo cannot be set here.')]
class UpdateHouse extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'name' => $schema->string(),
            'street' => $schema->string(),
            'zip' => $schema->string(),
            'city' => $schema->string(),
            'country' => $schema->string()->description('Two-letter code, default DE.'),
            'tax_number' => $schema->string(),
            'vat_id' => $schema->string(),
            'currency' => $schema->string()->enum(['EUR', 'CHF']),
            'timezone' => $schema->string(),
            'check_in_time' => $schema->string()->description('HH:MM'),
            'check_out_time' => $schema->string()->description('HH:MM'),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, VisibleHouses $houses, UpdateHouseAction $update): ResponseFactory
    {
        $id = (int) $request->validate(['id' => ['required', 'integer']])['id'];
        $house = $houses->find($request->user(), $id);
        RemoteHouseInput::assertAllowed($request->all());

        return Response::structured(['data' => (new HouseResource($update->handle($request->user(), $house, Arr::except($request->all(), 'id'))->refresh()))->resolve()]);
    }
}
