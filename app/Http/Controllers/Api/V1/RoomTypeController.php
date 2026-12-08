<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Inventory\ListRoomTypes;
use App\Actions\Inventory\SaveRoomType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\RoomTypeResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Zimmertypen des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class RoomTypeController extends Controller
{
    public function index(Request $request, ListRoomTypes $list): AnonymousResourceCollection
    {
        return RoomTypeResource::collection(
            $list->query($request->user(), $this->houseId($request))->with('amenities')->orderBy('code')->paginate()
        );
    }

    #[BodyParameter('code', type: 'string', required: true)]
    #[BodyParameter('name_de', type: 'string', required: true)]
    #[BodyParameter('name_en', type: 'string', required: true)]
    #[BodyParameter('max_occupancy', type: 'integer', required: true)]
    #[BodyParameter('is_dorm', type: 'boolean', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    #[BodyParameter('amenity_ids', type: 'array', required: false)]
    public function store(Request $request, SaveRoomType $save): RoomTypeResource
    {
        return new RoomTypeResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('code', type: 'string', required: false)]
    #[BodyParameter('name_de', type: 'string', required: false)]
    #[BodyParameter('name_en', type: 'string', required: false)]
    #[BodyParameter('max_occupancy', type: 'integer', required: false)]
    #[BodyParameter('is_dorm', type: 'boolean', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    #[BodyParameter('amenity_ids', type: 'array', required: false)]
    public function update(Request $request, SaveRoomType $save, int $id): RoomTypeResource
    {
        return new RoomTypeResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
