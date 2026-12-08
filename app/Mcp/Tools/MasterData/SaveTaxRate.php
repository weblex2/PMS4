<?php

namespace App\Mcp\Tools\MasterData;

use App\Actions\MasterData\SaveTaxRate as SaveTaxRateAction;
use App\Http\Resources\V1\TaxRateResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates a tax rate with its first value, or changes name/is_active of the one given by id.')]
class SaveTaxRate extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Omit to create a new entry.'),
            'name' => $schema->string(),
            'is_active' => $schema->boolean(),
            'valid_from' => $schema->string()->description('YYYY-MM-DD of the first value, only when creating.'),
            'rate' => $schema->number()->description('Percent 0-100 of the first value, only when creating.'),
        ];
    }

    protected function execute(Request $request, SaveTaxRateAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $data = Arr::only($request->all(), ['name', 'is_active', 'valid_from', 'rate']);

        $model = $action->handle($request->user(), $houseId, $data, $id === null ? null : (int) $id);

        return Response::structured(['data' => (new TaxRateResource($model))->resolve()]);
    }
}
