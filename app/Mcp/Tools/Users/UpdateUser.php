<?php

namespace App\Mcp\Tools\Users;

use App\Actions\Users\UpdateUserRemotely;
use App\Actions\Users\UserDirectory;
use App\Http\Resources\V1\UserResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use App\Support\I18n\Languages;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Changes the sent fields of a user (admins only).')]
class UpdateUser extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'first_name' => $schema->string(),
            'name' => $schema->string()->description('Last name.'),
            'email' => $schema->string(),
            'locale' => $schema->string()->enum(Languages::activeCodes()),
            'is_active' => $schema->boolean(),
            'houses' => $schema->array()->items($schema->integer())->description('Complete list of house ids.'),
            'confirm_house_removal' => $schema->boolean()->description('Must be true if removing a house deletes roles or exceptions.'),
        ];
    }

    protected function execute(Request $request, UserDirectory $users, UpdateUserRemotely $update): ResponseFactory
    {
        $id = (int) $request->validate(['id' => ['required', 'integer']])['id'];
        $user = $users->find($request->user(), $id);

        return Response::structured(['data' => (new UserResource($update->handle($request->user(), $user, Arr::except($request->all(), 'id'))->load('houses')))->resolve()]);
    }
}
