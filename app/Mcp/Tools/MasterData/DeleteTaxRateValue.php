<?php

namespace App\Mcp\Tools\MasterData;

use App\Actions\MasterData\DeleteTaxRateValue as DeleteTaxRateValueAction;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Deletes a value of a tax rate, also a past one. The last remaining value of a tax rate stays.')]
class DeleteTaxRateValue extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'id' => $schema->integer()->description('Tax rate id.')->required(),
            'value_id' => $schema->integer()->required(),
        ];
    }

    protected function execute(Request $request, DeleteTaxRateValueAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $ids = $request->validate(['id' => ['required', 'integer'], 'value_id' => ['required', 'integer']]);
        $action->handle($request->user(), $houseId, (int) $ids['id'], (int) $ids['value_id']);

        return Response::structured(['data' => ['id' => (int) $ids['value_id'], 'deleted' => true]]);
    }
}
