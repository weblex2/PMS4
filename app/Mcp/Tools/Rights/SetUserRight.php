<?php

namespace App\Mcp\Tools\Rights;

use App\Actions\Rights\DescribeUserRights;
use App\Actions\Rights\HouseUsers;
use App\Actions\Rights\SetUserHouseRight;
use App\Mcp\Tools\HouseTool;
use App\Support\Rights\PermissionCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Sets a personal right exception of a user in one house: allow, deny or null (as the roles say).')]
class SetUserRight extends HouseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'house_id' => $schema->integer()->required(),
            'user_id' => $schema->integer()->required(),
            'permission' => $schema->string()->enum(PermissionCatalog::keys())->required(),
            'effect' => $schema->string()->enum(['allow', 'deny', null])->nullable()->required(),
        ];
    }

    protected function execute(Request $request, HouseUsers $users, SetUserHouseRight $set, DescribeUserRights $describe): ResponseFactory
    {
        $houseId = $this->enterHouse($request);
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $target = $users->find($request->user(), $houseId, (int) $data['user_id']);
        $input = $request->validate([
            'permission' => ['required', Rule::in(PermissionCatalog::keys())],
            'effect' => ['present', 'nullable', Rule::in(['allow', 'deny'])],
        ]);

        $set->handle($request->user(), $target, $houseId, $input['permission'], $request->get('effect'));

        return Response::structured(['data' => $describe->handle($request->user(), $target, $houseId)]);
    }
}
