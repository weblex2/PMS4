<?php

namespace App\Actions\MasterData;

use App\Models\House\ArticleGroup;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class SaveArticleGroup
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, array $data, ?int $id = null): ArticleGroup
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $group = $id === null ? new ArticleGroup : ArticleGroup::query()->findOrFail($id);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        $present = $id === null ? ['required'] : ['sometimes', 'required'];

        $validated = Validator::make($data, [
            'name_de' => [...$present, 'string', 'max:255', Rule::unique(ArticleGroup::class, 'name_de')->ignore($id)],
            'name_en' => [...$present, 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], [
            'name_de' => __('pms.common.name_de'),
            'name_en' => __('pms.common.name_en'),
        ])->validate();

        DB::connection('house')->transaction(fn () => $group->fill($validated)->save());

        return $group;
    }
}
