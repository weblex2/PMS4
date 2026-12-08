<?php

namespace App\Http\Resources\V1;

use App\Models\House\Article;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Article */
class ArticleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_de' => $this->name_de,
            'name_en' => $this->name_en,
            'article_group_id' => $this->article_group_id,
            'unit' => $this->unit,
            'tax_rate_id' => $this->tax_rate_id,
            'revenue_account' => $this->revenue_account,
            'is_active' => $this->is_active,
        ];
    }
}
