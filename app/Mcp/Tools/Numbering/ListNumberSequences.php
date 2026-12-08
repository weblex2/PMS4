<?php

namespace App\Mcp\Tools\Numbering;

use App\Actions\Numbering\ListNumberSequences as ListNumberSequencesAction;
use App\Http\Resources\V1\NumberSequenceResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists the number ranges (admins only). house_id 0 means company-wide.')]
class ListNumberSequences extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->description('Page number, starting at 1.'),
        ];
    }

    protected function execute(Request $request, ListNumberSequencesAction $list): ResponseFactory
    {
        $query = $list->query($request->user());
        $page = (int) ($request->validate(['page' => ['integer', 'min:1']])['page'] ?? 1);
        $result = $query->orderBy('key')->orderBy('house_id')->paginate(page: $page);

        return Response::structured([
            'data' => NumberSequenceResource::collection($result->getCollection())->resolve(),
            'meta' => ['current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'total' => $result->total()],
        ]);
    }
}
