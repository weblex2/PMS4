<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Houses\CreateHouse;
use App\Actions\Houses\RemoteHouseInput;
use App\Actions\Houses\SetHouseActive;
use App\Actions\Houses\UpdateHouse;
use App\Actions\Houses\VisibleHouses;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\HouseResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HouseController extends Controller
{
    public function __construct(private readonly VisibleHouses $houses) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return HouseResource::collection($this->houses->query($request->user())->orderBy('name')->orderBy('id')->paginate());
    }

    public function show(Request $request, int $id): HouseResource
    {
        return new HouseResource($this->houses->find($request->user(), $id));
    }

    #[BodyParameter('name', type: 'string', required: true)]
    #[BodyParameter('street', type: 'string', required: false)]
    #[BodyParameter('zip', type: 'string', required: false)]
    #[BodyParameter('city', type: 'string', required: false)]
    #[BodyParameter('country', type: 'string', required: false)]
    #[BodyParameter('tax_number', type: 'string', required: false)]
    #[BodyParameter('vat_id', type: 'string', required: false)]
    #[BodyParameter('currency', type: 'string', required: false)]
    #[BodyParameter('timezone', type: 'string', required: false)]
    #[BodyParameter('check_in_time', type: 'string', required: false)]
    #[BodyParameter('check_out_time', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, CreateHouse $create): HouseResource
    {
        RemoteHouseInput::assertAllowed($request->all());

        return new HouseResource($create->handle($request->user(), $request->all())->refresh());
    }

    #[BodyParameter('name', type: 'string', required: false)]
    #[BodyParameter('street', type: 'string', required: false)]
    #[BodyParameter('zip', type: 'string', required: false)]
    #[BodyParameter('city', type: 'string', required: false)]
    #[BodyParameter('country', type: 'string', required: false)]
    #[BodyParameter('tax_number', type: 'string', required: false)]
    #[BodyParameter('vat_id', type: 'string', required: false)]
    #[BodyParameter('currency', type: 'string', required: false)]
    #[BodyParameter('timezone', type: 'string', required: false)]
    #[BodyParameter('check_in_time', type: 'string', required: false)]
    #[BodyParameter('check_out_time', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, UpdateHouse $update, int $id): HouseResource
    {
        $house = $this->houses->find($request->user(), $id);
        RemoteHouseInput::assertAllowed($request->all());

        return new HouseResource($update->handle($request->user(), $house, $request->all())->refresh());
    }

    public function setActive(Request $request, SetHouseActive $setActive, int $id): HouseResource
    {
        $house = $this->houses->find($request->user(), $id);
        $request->validate(['active' => ['required', 'boolean']]);

        return new HouseResource($setActive->handle($request->user(), $house, $request->boolean('active')));
    }
}
