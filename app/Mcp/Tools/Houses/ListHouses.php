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

#[Description('Lists the houses the user may see.')]
class ListHouses extends PmsTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->description('Page number, starting at 1.'),
        ];
    }

    protected function execute(Request $request, VisibleHouses $houses): ResponseFactory
    {
        $page = (int) ($request->validate(['page' => ['integer', 'min:1']])['page'] ?? 1);
        $result = $houses->query($request->user())->orderBy('name')->orderBy('id')->paginate(page: $page);

        return Response::structured([
            'data' => HouseResource::collection($result->getCollection())->resolve(),
            'meta' => ['current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'total' => $result->total()],
        ]);
    }
}
