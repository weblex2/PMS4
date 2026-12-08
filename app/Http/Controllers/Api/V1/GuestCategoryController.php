<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\MasterData\ListGuestCategories;
use App\Actions\MasterData\SaveGuestCategory;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\GuestCategoryResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Gästekategorien des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class GuestCategoryController extends Controller
{
    public function index(Request $request, ListGuestCategories $list): AnonymousResourceCollection
    {
        return GuestCategoryResource::collection(
            $list->query($request->user(), $this->houseId($request))->orderBy('name_de')->orderBy('id')->paginate()
        );
    }

    #[BodyParameter('name_de', type: 'string', required: true)]
    #[BodyParameter('name_en', type: 'string', required: true)]
    #[BodyParameter('age_from', type: 'integer', required: false)]
    #[BodyParameter('age_to', type: 'integer', required: false)]
    #[BodyParameter('is_companion', type: 'boolean', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, SaveGuestCategory $save): GuestCategoryResource
    {
        return new GuestCategoryResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('name_de', type: 'string', required: false)]
    #[BodyParameter('name_en', type: 'string', required: false)]
    #[BodyParameter('age_from', type: 'integer', required: false)]
    #[BodyParameter('age_to', type: 'integer', required: false)]
    #[BodyParameter('is_companion', type: 'boolean', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, SaveGuestCategory $save, int $id): GuestCategoryResource
    {
        return new GuestCategoryResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
