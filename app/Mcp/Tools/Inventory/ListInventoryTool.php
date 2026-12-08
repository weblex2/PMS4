<?php

namespace App\Mcp\Tools\Inventory;

use App\Mcp\Tools\HouseTool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

/** Seitenweise Ausgabe der Inventar-Listen. */
abstract class ListInventoryTool extends HouseTool
{
    /** @param class-string<JsonResource> $resource */
    protected function page(Request $request, Builder $query, string $resource): ResponseFactory
    {
        $page = (int) ($request->validate(['page' => ['integer', 'min:1']])['page'] ?? 1);
        $result = $query->paginate(page: $page);

        return Response::structured([
            'data' => $resource::collection($result->getCollection())->resolve(),
            'meta' => ['current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'total' => $result->total()],
        ]);
    }
}
