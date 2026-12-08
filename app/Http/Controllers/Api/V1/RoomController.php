<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Inventory\AddBed;
use App\Actions\Inventory\ListRooms;
use App\Actions\Inventory\SaveRoom;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\RoomResource;
use App\Http\Resources\V1\UnitResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Zimmer und Betten des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class RoomController extends Controller
{
    public function index(Request $request, ListRooms $list): AnonymousResourceCollection
    {
        return RoomResource::collection(
            $list->query($request->user(), $this->houseId($request))->with('units')->orderBy('number')->paginate()
        );
    }

    #[BodyParameter('number', type: 'string', required: true)]
    #[BodyParameter('floor', type: 'integer', required: false)]
    #[BodyParameter('room_type_id', type: 'integer', required: true)]
    #[BodyParameter('gender', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, SaveRoom $save): RoomResource
    {
        return new RoomResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('number', type: 'string', required: false)]
    #[BodyParameter('floor', type: 'integer', required: false)]
    #[BodyParameter('room_type_id', type: 'integer', required: false)]
    #[BodyParameter('gender', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, SaveRoom $save, int $id): RoomResource
    {
        return new RoomResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    #[BodyParameter('label', type: 'string', required: true)]
    public function addBed(Request $request, AddBed $add, int $id): UnitResource
    {
        return new UnitResource($add->handle($request->user(), $this->houseId($request), $id, $request->all()));
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
