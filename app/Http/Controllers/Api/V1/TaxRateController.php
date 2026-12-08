<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\MasterData\DeleteTaxRateValue;
use App\Actions\MasterData\ListTaxRates;
use App\Actions\MasterData\SaveTaxRate;
use App\Actions\MasterData\SetTaxRateValue;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\TaxRateResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Steuersätze des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class TaxRateController extends Controller
{
    public function index(Request $request, ListTaxRates $list): AnonymousResourceCollection
    {
        return TaxRateResource::collection(
            $list->query($request->user(), $this->houseId($request))->orderBy('name')->orderBy('id')->paginate()
        );
    }

    #[BodyParameter('name', type: 'string', required: true)]
    #[BodyParameter('valid_from', type: 'string', required: true)]
    #[BodyParameter('rate', type: 'number', required: true)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, SaveTaxRate $save): TaxRateResource
    {
        return new TaxRateResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('name', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, SaveTaxRate $save, int $id): TaxRateResource
    {
        return new TaxRateResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    #[BodyParameter('valid_from', type: 'string', required: true)]
    #[BodyParameter('rate', type: 'number', required: true)]
    public function setValue(Request $request, SetTaxRateValue $set, int $id): TaxRateResource
    {
        return new TaxRateResource($set->handle($request->user(), $this->houseId($request), $id, $request->all()));
    }

    public function destroyValue(Request $request, DeleteTaxRateValue $delete, int $id, int $valueId): Response
    {
        $delete->handle($request->user(), $this->houseId($request), $id, $valueId);

        return response()->noContent();
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
