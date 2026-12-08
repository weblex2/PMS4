<?php

namespace App\Mcp\Tools\Users;

use App\Http\Resources\V1\UserResource;
use App\Mcp\Tools\PmsTool;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Returns the user the access token belongs to.')]
class Whoami extends PmsTool
{
    protected function execute(Request $request): ResponseFactory
    {
        return Response::structured(['data' => (new UserResource($request->user()))->resolve()]);
    }
}
