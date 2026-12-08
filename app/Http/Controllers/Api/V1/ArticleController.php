<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\MasterData\ListArticles;
use App\Actions\MasterData\SaveArticle;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Resources\V1\ArticleResource;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Artikel des gewählten Hauses (X-House-Id). Rechte und Validierung liegen in den Actions. */
class ArticleController extends Controller
{
    public function index(Request $request, ListArticles $list): AnonymousResourceCollection
    {
        return ArticleResource::collection(
            $list->query($request->user(), $this->houseId($request))->orderBy('name_de')->paginate()
        );
    }

    #[BodyParameter('name_de', type: 'string', required: true)]
    #[BodyParameter('name_en', type: 'string', required: true)]
    #[BodyParameter('article_group_id', type: 'int', required: true)]
    #[BodyParameter('unit', type: 'string', required: true)]
    #[BodyParameter('tax_rate_id', type: 'int', required: true)]
    #[BodyParameter('revenue_account', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function store(Request $request, SaveArticle $save): ArticleResource
    {
        return new ArticleResource($save->handle($request->user(), $this->houseId($request), $request->all()));
    }

    #[BodyParameter('name_de', type: 'string', required: false)]
    #[BodyParameter('name_en', type: 'string', required: false)]
    #[BodyParameter('article_group_id', type: 'int', required: false)]
    #[BodyParameter('unit', type: 'string', required: false)]
    #[BodyParameter('tax_rate_id', type: 'int', required: false)]
    #[BodyParameter('revenue_account', type: 'string', required: false)]
    #[BodyParameter('is_active', type: 'boolean', required: false)]
    public function update(Request $request, SaveArticle $save, int $id): ArticleResource
    {
        return new ArticleResource($save->handle($request->user(), $this->houseId($request), $request->all(), $id));
    }

    private function houseId(Request $request): int
    {
        return $request->attributes->get(ResolveApiHouse::ATTRIBUTE);
    }
}
