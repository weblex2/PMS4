<?php

namespace App\Mcp\Tools\MasterData;

use App\Actions\MasterData\SetTaxRateValue as SetTaxRateValueAction;
use App\Http\Resources\V1\TaxRateResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Adds the value of a tax rate valid from a date, or replaces a future one. Values already in effect cannot be replaced.')]
class SetTaxRateValue extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Tax rate id.')->required(),
            'valid_from' => $schema->string()->description('YYYY-MM-DD')->required(),
            'rate' => $schema->number()->description('Percent 0-100.')->required(),
        ];
    }

    protected function execute(Request $request, SetTaxRateValueAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $id = (int) $request->validate(['id' => ['required', 'integer']])['id'];
        $tax = $action->handle($request->user(), $houseId, $id, Arr::only($request->all(), ['valid_from', 'rate']));

        return Response::structured(['data' => (new TaxRateResource($tax))->resolve()]);
    }
}
