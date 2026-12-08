<?php

namespace App\Mcp\Tools\Rights;

use App\Actions\Rights\ListRoles as ListRolesAction;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Lists the role templates; with user_id also whether each role is assignable to that user.')]
class ListRoles extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'user_id' => $schema->integer(),
        ];
    }

    protected function execute(Request $request, ListRolesAction $roles): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $data = $request->validate(['user_id' => ['sometimes', 'integer']]);

        return Response::structured(['data' => $roles->handle(
            $request->user(),
            $houseId,
            isset($data['user_id']) ? (int) $data['user_id'] : null,
        )]);
    }
}
