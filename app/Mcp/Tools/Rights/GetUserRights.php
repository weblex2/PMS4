<?php

namespace App\Mcp\Tools\Rights;

use App\Actions\Rights\DescribeUserRights;
use App\Actions\Rights\HouseUsers;
use App\Mcp\Tools\HouseTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Returns roles and effective rights of a user in one house.')]
class GetUserRights extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'user_id' => $schema->integer()->required(),
        ];
    }

    protected function execute(Request $request, HouseUsers $users, DescribeUserRights $describe): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $target = $users->find($request->user(), $houseId, (int) $data['user_id']);

        return Response::structured(['data' => $describe->handle($request->user(), $target, $houseId)]);
    }
}
