<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Numbering\DeleteNumberSequence;
use App\Actions\Numbering\ListNumberSequences;
use App\Actions\Numbering\SaveNumberSequence;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NumberSequenceResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Zentrale Nummernkreise (nur Admin, ohne X-House-Id). Rechte und Validierung liegen in den Actions. */
class NumberSequenceController extends Controller
{
    public function index(Request $request, ListNumberSequences $list): AnonymousResourceCollection
    {
        return NumberSequenceResource::collection(
            $list->query($request->user())->orderBy('key')->orderBy('house_id')->paginate()
        );
    }

    #[BodyParameter('key', type: 'string', required: true)]
    #[BodyParameter('house_id', type: 'integer', required: false)]
    #[BodyParameter('prefix', type: 'string', required: false)]
    #[BodyParameter('start_value', type: 'integer', required: false)]
    #[BodyParameter('digits', type: 'integer', required: false)]
    #[BodyParameter('reset', type: 'string', required: false)]
    #[BodyParameter('gapless', type: 'boolean', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, SaveNumberSequence $save): NumberSequenceResource
    {
        return new NumberSequenceResource($save->handle($request->user(), $request->all()));
    }

    #[BodyParameter('key', type: 'string', required: false)]
    #[BodyParameter('house_id', type: 'integer', required: false)]
    #[BodyParameter('prefix', type: 'string', required: false)]
    #[BodyParameter('start_value', type: 'integer', required: false)]
    #[BodyParameter('digits', type: 'integer', required: false)]
    #[BodyParameter('reset', type: 'string', required: false)]
    #[BodyParameter('gapless', type: 'boolean', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, SaveNumberSequence $save, int $id): NumberSequenceResource
    {
        return new NumberSequenceResource($save->handle($request->user(), $request->all(), $id));
    }

    public function destroy(Request $request, DeleteNumberSequence $delete, int $id): Response
    {
        $delete->handle($request->user(), $id);

        return response()->noContent();
    }
}
