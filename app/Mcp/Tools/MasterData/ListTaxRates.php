<?php

namespace App\Mcp\Tools\MasterData;

use App\Actions\MasterData\ListTaxRates as ListTaxRatesAction;
use App\Http\Resources\V1\TaxRateResource;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists the tax rates of one house with all values.')]
class ListTaxRates extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'page' => $schema->integer()->description('Page number, starting at 1.'),
        ];
    }

    protected function execute(Request $request, ListTaxRatesAction $action): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $page = (int) ($request->validate(['page' => ['integer', 'min:1']])['page'] ?? 1);
        $result = $action->query($request->user(), $houseId)->orderBy('name')->orderBy('id')->paginate(page: $page);

        return Response::structured([
            'data' => TaxRateResource::collection($result->getCollection())->resolve(),
            'meta' => ['current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'total' => $result->total()],
        ]);
    }
}
