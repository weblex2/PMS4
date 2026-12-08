<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Inventory\ListUnits;
use App\Actions\Inventory\UpdateUnit;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\UnitResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Units des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class UnitController extends Controller
{
    public function index(Request $request, ListUnits $list): AnonymousResourceCollection
    {
        return UnitResource::collection(
            $list->query($request->user(), $this->houseId($request))->orderBy('room_id')->orderBy('id')->paginate()
        );
    }

    #[BodyParameter('label', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, UpdateUnit $update, int $id): UnitResource
    {
        return new UnitResource($update->handle($request->user(), $this->houseId($request), $id, $request->all()));
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
