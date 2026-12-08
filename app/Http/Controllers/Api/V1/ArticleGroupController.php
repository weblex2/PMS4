<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\MasterData\ListArticleGroups;
use App\Actions\MasterData\SaveArticleGroup;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\ArticleGroupResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Artikelgruppen des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class ArticleGroupController extends Controller
{
    public function index(Request $request, ListArticleGroups $list): AnonymousResourceCollection
    {
        return ArticleGroupResource::collection(
            $list->query($request->user(), $this->houseId($request))->orderBy('name_de')->paginate()
        );
    }

    #[BodyParameter('name_de', type: 'string', required: true)]
    #[BodyParameter('name_en', type: 'string', required: true)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, SaveArticleGroup $save): ArticleGroupResource
    {
        return new ArticleGroupResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('name_de', type: 'string', required: false)]
    #[BodyParameter('name_en', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, SaveArticleGroup $save, int $id): ArticleGroupResource
    {
        return new ArticleGroupResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
