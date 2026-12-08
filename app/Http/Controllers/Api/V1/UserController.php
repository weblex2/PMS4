<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\CreateUserRemotely;
use App\Actions\Users\SetUserActive;
use App\Actions\Users\UpdateUserRemotely;
use App\Actions\Users\UserDirectory;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(private readonly UserDirectory $users) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection(
            $this->users->query($request->user())->with('houses')->orderBy('name')->orderBy('id')->paginate()
        );
    }

    public function show(Request $request, int $id): UserResource
    {
        return new UserResource($this->users->find($request->user(), $id)->load('houses'));
    }

    public function store(Request $request, CreateUserRemotely $create): UserResource
    {
        return new UserResource($create->handle($request->user(), $request->all())->load('houses'));
    }

    public function update(Request $request, UpdateUserRemotely $update, int $id): UserResource
    {
        $user = $this->users->find($request->user(), $id);

        return new UserResource($update->handle($request->user(), $user, $request->all())->load('houses'));
    }

    public function setActive(Request $request, SetUserActive $setActive, int $id): UserResource
    {
        $user = $this->users->find($request->user(), $id);
        $request->validate(['active' => ['required', 'boolean']]);

        return new UserResource($setActive->handle($request->user(), $user, $request->boolean('active'))->load('houses'));
    }
}
