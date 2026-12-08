<?php

namespace App\Actions\MasterData;

use App\Models\House\GuestCategory;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class SaveGuestCategory
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, array $data, ?int $id = null): GuestCategory
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $category = $id === null ? new GuestCategory : GuestCategory::query()->findOrFail($id);
        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
        $present = $id === null ? ['required'] : ['sometimes', 'required'];
        $age = ['sometimes', 'nullable', 'integer', 'min:0', 'max:120'];

        $validator = Validator::make($data, [
            'name_de' => [...$present, 'string', 'max:255', Rule::unique(GuestCategory::class, 'name_de')->ignore($id)],
            'name_en' => [...$present, 'string', 'max:255'],
            'age_from' => $age,
            'age_to' => $age,
            'is_companion' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ], [], [
            'name_de' => __('pms.common.name_de'),
            'name_en' => __('pms.common.name_en'),
            'age_from' => __('pms.guest_category.fields.age_from'),
            'age_to' => __('pms.guest_category.fields.age_to'),
        ]);

        // Von/bis gegen den zusammengeführten Stand prüfen.
        $validator->after(function ($validator) use ($data, $category) {
            if ($validator->errors()->hasAny(['age_from', 'age_to'])) {
                return;
            }

            $from = array_key_exists('age_from', $data) ? $data['age_from'] : $category->age_from;
            $to = array_key_exists('age_to', $data) ? $data['age_to'] : $category->age_to;

            if ($from !== null && $to !== null && (int) $from > (int) $to) {
                $validator->errors()->add('age_to', __('pms.guest_category.errors.age_range'));
            }
        });

        $validated = $validator->validate();

        DB::connection('house')->transaction(fn () => $category->fill($validated)->save());

        return $category;
    }
}
