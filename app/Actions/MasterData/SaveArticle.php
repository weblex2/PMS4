<?php

namespace App\Actions\MasterData;

use App\Models\House\Article;
use App\Models\House\ArticleGroup;
use App\Models\House\TaxRate;
use App\Models\User;
use App\Support\MasterData\ArticleUnit;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class SaveArticle
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, array $data, ?int $id = null): Article
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $article = $id === null ? new Article : Article::query()->findOrFail($id);
        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
        $present = $id === null ? ['required'] : ['sometimes', 'required'];

        $validated = Validator::make($data, [
            'name_de' => [...$present, 'string', 'max:255'],
            'name_en' => [...$present, 'string', 'max:255'],
            'article_group_id' => [...$present, 'integer', $this->activeOr(ArticleGroup::class, $article->article_group_id)],
            'unit' => [...$present, Rule::enum(ArticleUnit::class)],
            'tax_rate_id' => [...$present, 'integer', $this->activeOr(TaxRate::class, $article->tax_rate_id)],
            'revenue_account' => ['sometimes', 'nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], [
            'name_de' => __('pms.common.name_de'),
            'name_en' => __('pms.common.name_en'),
            'article_group_id' => __('pms.article.fields.group'),
            'unit' => __('pms.article.fields.unit'),
            'tax_rate_id' => __('pms.article.fields.tax_rate'),
            'revenue_account' => __('pms.article.fields.revenue_account'),
        ])->validate();

        DB::connection('house')->transaction(fn () => $article->fill($validated)->save());

        return $article;
    }

    /** Aktiv und aus diesem Haus; die bestehende Zuordnung bleibt auch inaktiv gültig. */
    private function activeOr(string $model, ?int $current): Exists
    {
        return Rule::exists($model, 'id')->where(fn ($query) => $query->where(
            fn ($query) => $query->where('is_active', true)->orWhere('id', $current)
        ));
    }
}
