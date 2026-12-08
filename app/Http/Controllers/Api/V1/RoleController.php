<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Rights\ListRoles;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function index(Request $request, ListRoles $roles): JsonResponse
    {
        $request->validate(['user_id' => ['sometimes', 'integer']]);

        return new JsonResponse(['data' => $roles->handle(
            $request->user(),
            $request->attributes->get(ResolveApiHouse::ATTRIBUTE),
            $request->has('user_id') ? $request->integer('user_id') : null,
        )]);
    }
}
