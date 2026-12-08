<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Inventory\DeleteUnitBlock;
use App\Actions\Inventory\ListUnitBlocks;
use App\Actions\Inventory\SaveUnitBlock;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\UnitBlockResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Sperren des gewählten Hauses (X-House-Id). `ends_on` ist exklusiv. Rechte und Validierung liegen in den Actions. */
class UnitBlockController extends Controller
{
    public function index(Request $request, ListUnitBlocks $list): AnonymousResourceCollection
    {
        return UnitBlockResource::collection(
            $list->query($request->user(), $this->houseId($request))->orderBy('starts_on')->orderBy('id')->paginate()
        );
    }

    #[BodyParameter('unit_id', type: 'integer', required: true)]
    #[BodyParameter('kind', type: 'string', required: true)]
    #[BodyParameter('starts_on', type: 'string', required: true)]
    #[BodyParameter('ends_on', type: 'string', required: true)]
    #[BodyParameter('reason', type: 'string', required: true)]
    public function store(Request $request, SaveUnitBlock $save): UnitBlockResource
    {
        return new UnitBlockResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('unit_id', type: 'integer', required: false)]
    #[BodyParameter('kind', type: 'string', required: false)]
    #[BodyParameter('starts_on', type: 'string', required: false)]
    #[BodyParameter('ends_on', type: 'string', required: false)]
    #[BodyParameter('reason', type: 'string', required: false)]
    public function update(Request $request, SaveUnitBlock $save, int $id): UnitBlockResource
    {
        return new UnitBlockResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    public function destroy(Request $request, DeleteUnitBlock $delete, int $id): Response
    {
        $delete->handle($request->user(), $this->houseId($request), $id);

        return response()->noContent();
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
