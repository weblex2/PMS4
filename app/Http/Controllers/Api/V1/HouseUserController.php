<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Rights\AssignUserHouseRoles;
use App\Actions\Rights\DelegationRules;
use App\Actions\Rights\HouseUsers;
use App\Actions\Rights\SetUserHouseRight;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use App\Support\Rights\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Benutzer des gewählten Hauses (X-House-Id) mit Rollen und Ausnahmen. */
class HouseUserController extends Controller
{
    public function __construct(
        private readonly HouseUsers $users,
        private readonly DelegationRules $rules,
        private readonly EffectivePermissions $permissions,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection(
            $this->users->query($request->user(), $this->houseId($request))->orderBy('name')->orderBy('id')->paginate()
        );
    }

    public function rights(Request $request, int $id): JsonResponse
    {
        $target = $this->users->find($request->user(), $this->houseId($request), $id);

        return $this->rightsOf($request->user(), $target, $this->houseId($request));
    }

    public function setRoles(Request $request, AssignUserHouseRoles $assign, int $id): JsonResponse
    {
        $houseId = $this->houseId($request);
        $target = $this->users->find($request->user(), $houseId, $id);
        // Nur die Eingabeform; was erlaubt ist, entscheidet die Action (D-04).
        $request->validate([
            'role_ids' => ['present', 'array', 'list'],
            'role_ids.*' => ['integer:strict'],
        ]);

        $assign->handle($request->user(), $target, $houseId, $request->input('role_ids'));

        return $this->rightsOf($request->user(), $target, $houseId);
    }

    public function setRight(Request $request, SetUserHouseRight $set, int $id, string $permission): JsonResponse
    {
        $houseId = $this->houseId($request);
        $target = $this->users->find($request->user(), $houseId, $id);
        Validator::make(['permission' => $permission] + $request->only('effect'), [
            'permission' => [Rule::in(PermissionCatalog::keys())],
            'effect' => ['present', 'nullable', Rule::in(['allow', 'deny'])],
        ])->validate();

        $set->handle($request->user(), $target, $houseId, $permission, $request->input('effect'));

        return $this->rightsOf($request->user(), $target, $houseId);
    }

    private function rightsOf(User $actor, User $target, int $houseId): JsonResponse
    {
        return new JsonResponse(['data' => [
            'user_id' => $target->id,
            'role_ids' => $this->permissions->roleIds($target, $houseId),
            'permissions' => $this->permissions->explain($target, $houseId),
            'assignable_role_ids' => $this->rules->assignableRoleIds($actor, $target, $houseId),
            'rights_blocker' => $this->rules->rightsBlocker($actor, $target, $houseId),
        ]]);
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
