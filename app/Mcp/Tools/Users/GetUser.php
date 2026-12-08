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

#[Description('Returns one user (admins only).')]
class GetUser extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function execute(Request $request, UserDirectory $users): ResponseFactory
    {
        $id = (int) $request->validate(['id' => ['required', 'integer']])['id'];

        return Response::structured(['data' => (new UserResource($users->find($request->user(), $id)->load('houses')))->resolve()]);
    }
}
