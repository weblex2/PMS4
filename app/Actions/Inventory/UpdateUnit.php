<?php

namespace App\Actions\Inventory;

use App\Models\House\Unit;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class UpdateUnit
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ändert nur gesendete Felder. Die room-Unit folgt dem Zimmer und ist nicht einzeln änderbar.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, int $unitId, array $data): Unit
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $unit = Unit::query()->findOrFail($unitId);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);

        if ($unit->kind === 'room') {
            $errors = array_map(fn () => __('pms.bed.errors.room_unit'), array_intersect_key($data, ['label' => 1, 'is_active' => 1]));

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            return $unit;
        }

        $validated = Validator::make($data, [
            'label' => ['sometimes', 'required', 'string', 'max:30',
                Rule::unique(Unit::class, 'label')->where('room_id', $unit->room_id)->where('kind', 'bed')->ignore($unit->id)],
            'is_active' => ['sometimes', 'boolean'],
        ], [], ['label' => __('pms.bed.fields.label')])->validate();

        if (($validated['is_active'] ?? false) && ! $unit->is_active && ! $unit->room->roomType->is_dorm) {
            throw ValidationException::withMessages(['is_active' => __('pms.room.errors.not_dorm')]);
        }

        DB::connection('house')->transaction(fn () => $unit->fill($validated)->save());

        return $unit;
    }
}
