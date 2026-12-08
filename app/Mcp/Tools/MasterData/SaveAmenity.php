<?php

namespace App\Mcp\Tools\MasterData;

use App\Actions\MasterData\SaveAmenity as SaveAmenityAction;
use App\Http\Resources\V1\AmenityResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates an amenity of one house, or changes the one given by id. With id only the sent fields change.')]
class SaveAmenity extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Omit to create a new amenity.'),
            'name_de' => $schema->string()->description('German name, required when creating.'),
            'name_en' => $schema->string()->description('English name, required when creating.'),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, SaveAmenityAction $save): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $data = Arr::only($request->all(), ['name_de', 'name_en', 'is_active']);

        $amenity = $save->handle($request->user(), $houseId, $data, $id === null ? null : (int) $id);

        return Response::structured(['data' => (new AmenityResource($amenity))->resolve()]);
    }
}
