<?php

namespace App\Actions\Inventory;

use App\Models\House\Amenity;
use App\Models\House\RoomType;
use App\Models\House\Unit;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SaveRoomType
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, array $data, ?int $id = null): RoomType
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $type = $id === null ? new RoomType : RoomType::query()->findOrFail($id);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        $present = $id === null ? ['required'] : ['sometimes', 'required'];

        $validated = Validator::make($data, [
            'code' => [...$present, 'string', 'max:20', Rule::unique(RoomType::class, 'code')->ignore($id)],
            'name_de' => [...$present, 'string', 'max:255'],
            'name_en' => [...$present, 'string', 'max:255'],
            'max_occupancy' => [...$present, 'integer', 'between:1,100'],
            'is_dorm' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'amenity_ids' => ['sometimes', 'array'],
            'amenity_ids.*' => ['integer', Rule::exists(Amenity::class, 'id')],
        ], [], [
            'code' => __('pms.room_type.fields.code'),
            'name_de' => __('pms.common.name_de'),
            'name_en' => __('pms.common.name_en'),
            'max_occupancy' => __('pms.room_type.fields.max_occupancy'),
        ])->validate();

        DB::connection('house')->transaction(function () use ($type, $validated) {
            if ($type->exists && array_key_exists('is_dorm', $validated) && ! $validated['is_dorm']
                && Unit::query()->where('kind', 'bed')->where('is_active', true)
                    ->whereHas('room', fn ($room) => $room->where('room_type_id', $type->id))->exists()) {
                throw ValidationException::withMessages(['is_dorm' => __('pms.room_type.errors.has_beds')]);
            }

            $type->fill($validated)->save();

            if (array_key_exists('amenity_ids', $validated)) {
                $this->syncAmenities($type, $validated['amenity_ids']);
            }
        });

        return $type;
    }

    /**
     * Pivot-Änderungen feuern keine Model-Events, deshalb eigener Audit-Eintrag.
     *
     * @param  array<int, int|string>  $ids
     */
    private function syncAmenities(RoomType $type, array $ids): void
    {
        $current = fn (): array => $type->amenities()->orderBy('amenities.id')->pluck('amenities.id')->all();
        $old = $current();
        $type->amenities()->sync($ids);
        $new = $current();

        if ($old !== $new) {
            $type->recordAudit('updated', ['amenity_ids' => $old], ['amenity_ids' => $new]);
        }
    }
}
