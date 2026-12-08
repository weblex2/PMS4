<?php

namespace App\Mcp\Tools\Users;

use App\Actions\Users\UserDirectory;
use App\Http\Resources\V1\UserResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists all users (admins only).')]
class ListUsers extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->description('Page number, starting at 1.'),
        ];
    }

    protected function execute(Request $request, UserDirectory $users): ResponseFactory
    {
        $page = (int) ($request->validate(['page' => ['integer', 'min:1']])['page'] ?? 1);
        $result = $users->query($request->user())->with('houses')->orderBy('name')->orderBy('id')->paginate(page: $page);

        return Response::structured([
            'data' => UserResource::collection($result->getCollection())->resolve(),
            'meta' => ['current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'total' => $result->total()],
        ]);
    }
}
