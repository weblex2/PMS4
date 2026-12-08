<?php

namespace App\Mcp\Tools\Users;

use App\Actions\Users\SetUserActive as SetUserActiveAction;
use App\Actions\Users\UserDirectory;
use App\Http\Resources\V1\UserResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Activates or deactivates a user (admins only).')]
class SetUserActive extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'active' => $schema->boolean()->required(),
        ];
    }

    protected function execute(Request $request, UserDirectory $users, SetUserActiveAction $setActive): ResponseFactory
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'active' => ['required', 'boolean']]);
        $user = $users->find($request->user(), (int) $data['id']);

        return Response::structured(['data' => (new UserResource($setActive->handle($request->user(), $user, (bool) $data['active'])->load('houses')))->resolve()]);
    }
}
