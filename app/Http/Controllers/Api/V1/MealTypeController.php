<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\MasterData\ListMealTypes;
use App\Actions\MasterData\SaveMealType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\MealTypeResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Verpflegungsarten des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class MealTypeController extends Controller
{
    public function index(Request $request, ListMealTypes $list): AnonymousResourceCollection
    {
        return MealTypeResource::collection(
            $list->query($request->user(), $this->houseId($request))->with('components')->orderBy('code')->paginate()
        );
    }

    #[BodyParameter('code', type: 'string', required: true)]
    #[BodyParameter('name_de', type: 'string', required: true)]
    #[BodyParameter('name_en', type: 'string', required: true)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    #[BodyParameter('component_ids', type: 'int[]', required: false)]
    public function store(Request $request, SaveMealType $save): MealTypeResource
    {
        return new MealTypeResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('code', type: 'string', required: false)]
    #[BodyParameter('name_de', type: 'string', required: false)]
    #[BodyParameter('name_en', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    #[BodyParameter('component_ids', type: 'int[]', required: false)]
    public function update(Request $request, SaveMealType $save, int $id): MealTypeResource
    {
        return new MealTypeResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
