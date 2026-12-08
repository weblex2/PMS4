<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\MasterData\ListAmenities;
use App\Actions\MasterData\SaveAmenity;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\AmenityResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Ausstattung des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class AmenityController extends Controller
{
    public function index(Request $request, ListAmenities $list): AnonymousResourceCollection
    {
        return AmenityResource::collection(
            $list->query($request->user(), $this->houseId($request))->orderBy('name_de')->orderBy('id')->paginate()
        );
    }

    #[BodyParameter('name_de', type: 'string', required: true)]
    #[BodyParameter('name_en', type: 'string', required: true)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, SaveAmenity $save): AmenityResource
    {
        return new AmenityResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('name_de', type: 'string', required: false)]
    #[BodyParameter('name_en', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, SaveAmenity $save, int $id): AmenityResource
    {
        return new AmenityResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
