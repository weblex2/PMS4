<?php

namespace App\Actions\MasterData;

use App\Models\House\MealType;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SaveMealType
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, array $data, ?int $id = null): MealType
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $meal = $id === null ? new MealType : MealType::query()->findOrFail($id);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        $present = $id === null ? ['required'] : ['sometimes', 'required'];

        $validated = Validator::make($data, [
            'code' => [...$present, 'string', 'max:20', Rule::unique(MealType::class, 'code')->ignore($id)],
            'name_de' => [...$present, 'string', 'max:255'],
            'name_en' => [...$present, 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'component_ids' => ['sometimes', 'array'],
            'component_ids.*' => ['integer', Rule::exists(MealType::class, 'id')],
        ], [], [
            'code' => __('pms.meal_type.fields.code'),
            'name_de' => __('pms.common.name_de'),
            'name_en' => __('pms.common.name_en'),
            'component_ids' => __('pms.meal_type.fields.components'),
        ])->validate();

        DB::connection('house')->transaction(function () use ($meal, $validated) {
            $components = $validated['component_ids'] ?? null;

            if ($components !== null) {
                // Sperre über die kleine Tabelle, damit parallel keine Verschachtelung entsteht.
                MealType::query()->lockForUpdate()->pluck('id');
                $this->assertFlat($meal, array_map('intval', $components));
            }

            $meal->fill($validated)->save();

            if ($components !== null) {
                $this->syncComponents($meal, $components);
            }
        });

        return $meal;
    }

    /**
     * Genau eine Ebene: kein Selbstbezug, Bausteine haben keine Bausteine.
     *
     * @param  array<int, int>  $ids
     */
    private function assertFlat(MealType $meal, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $error = match (true) {
            $meal->exists && in_array($meal->id, $ids, true) => 'self',
            MealType::query()->whereKey($ids)->whereHas('components')->exists() => 'nested',
            $meal->exists && MealType::query()->whereHas('components', fn ($q) => $q->whereKey($meal->id))->exists() => 'is_component',
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['component_ids' => __('pms.meal_type.errors.'.$error)]);
        }
    }

    /**
     * Pivot-Änderungen feuern keine Model-Events, deshalb eigener Audit-Eintrag.
     *
     * @param  array<int, int|string>  $ids
     */
    private function syncComponents(MealType $meal, array $ids): void
    {
        $current = fn (): array => $meal->components()->orderBy('meal_types.id')->pluck('meal_types.id')->all();
        $old = $current();
        $meal->components()->sync($ids);
        $new = $current();

        if ($old !== $new) {
            $meal->recordAudit('updated', ['component_ids' => $old], ['component_ids' => $new]);
        }
    }
}
