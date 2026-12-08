<?php

namespace App\Mcp\Tools\Houses;

use App\Actions\Houses\CreateHouse as CreateHouseAction;
use App\Actions\Houses\RemoteHouseInput;
use App\Http\Resources\V1\HouseResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates a house (admins only). The logo cannot be set here.')]
class CreateHouse extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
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

    protected function execute(Request $request, CreateHouseAction $create): ResponseFactory
    {
        // Rohe Argumente prüfen, damit Verbotenes nicht still verworfen wird.
        RemoteHouseInput::assertAllowed($request->all());

        return Response::structured(['data' => (new HouseResource($create->handle($request->user(), $request->all())->refresh()))->resolve()]);
    }
}
