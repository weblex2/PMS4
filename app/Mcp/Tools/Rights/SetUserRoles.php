<?php

namespace App\Mcp\Tools\Rights;

use App\Actions\Rights\AssignUserHouseRoles;
use App\Actions\Rights\DescribeUserRights;
use App\Actions\Rights\HouseUsers;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Sets the roles of a user in one house. Existing roles you may not assign are kept.')]
class SetUserRoles extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'user_id' => $schema->integer()->required(),
            'role_ids' => $schema->array()->items($schema->integer())->required(),
        ];
    }

    protected function execute(Request $request, HouseUsers $users, AssignUserHouseRoles $assign, DescribeUserRights $describe): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $target = $users->find($request->user(), $houseId, (int) $data['user_id']);
        // Nur die Eingabeform; was erlaubt ist, entscheidet die Action (D-04).
        $request->validate([
            'role_ids' => ['present', 'array', 'list'],
            'role_ids.*' => ['integer:strict'],
        ]);

        $assign->handle($request->user(), $target, $houseId, $request->get('role_ids'));

        return Response::structured(['data' => $describe->handle($request->user(), $target, $houseId)]);
    }
}
