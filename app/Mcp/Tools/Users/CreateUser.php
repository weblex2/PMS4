<?php

namespace App\Mcp\Tools\Users;

use App\Actions\Users\CreateUserRemotely;
use App\Http\Resources\V1\UserResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use App\Support\I18n\Languages;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates a user (admins only). An admin has to set the password in the web interface before the first login.')]
class CreateUser extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'first_name' => $schema->string()->required(),
            'name' => $schema->string()->description('Last name.')->required(),
            'email' => $schema->string()->required(),
            'locale' => $schema->string()->enum(Languages::activeCodes()),
            'is_active' => $schema->boolean(),
            'houses' => $schema->array()->items($schema->integer())->description('Complete list of house ids.'),
        ];
    }

    protected function execute(Request $request, CreateUserRemotely $create): ResponseFactory
    {
        return Response::structured(['data' => (new UserResource($create->handle($request->user(), $request->all())->load('houses')))->resolve()]);
    }
}
