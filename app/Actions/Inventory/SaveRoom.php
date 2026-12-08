<?php

namespace App\Actions\Inventory;

use App\Models\House\Room;
use App\Models\House\RoomType;
use App\Models\House\Unit;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SaveRoom
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel).
     * Neue Zimmer bekommen genau eine Unit kind=room; ihr label folgt der Nummer.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, array $data, ?int $id = null): Room
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $room = $id === null ? new Room : Room::query()->findOrFail($id);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        $present = $id === null ? ['required'] : ['sometimes', 'required'];

        $validated = Validator::make($data, [
            'number' => [...$present, 'string', 'max:20', Rule::unique(Room::class, 'number')->ignore($id)],
            'floor' => ['sometimes', 'nullable', 'integer', 'between:-20,200'],
            'room_type_id' => [...$present, 'integer', Rule::exists(RoomType::class, 'id')],
            'gender' => ['sometimes', 'required', Rule::in(['mixed', 'female', 'male'])],
            'is_active' => ['sometimes', 'boolean'],
        ], [], [
            'number' => __('pms.room.fields.number'),
            'floor' => __('pms.room.fields.floor'),
            'room_type_id' => __('pms.room.fields.type'),
            'gender' => __('pms.room.fields.gender'),
        ])->validate();

        // Ein bereits zugeordneter, inzwischen inaktiver Typ bleibt speicherbar.
        if (isset($validated['room_type_id']) && (int) $validated['room_type_id'] !== $room->room_type_id
            && ! RoomType::query()->findOrFail($validated['room_type_id'])->is_active) {
            throw ValidationException::withMessages(['room_type_id' => __('pms.room.errors.inactive_type')]);
        }

        DB::connection('house')->transaction(function () use ($room, $validated) {
            if ($room->exists && isset($validated['room_type_id'])
                && ! RoomType::query()->findOrFail($validated['room_type_id'])->is_dorm
                && $room->beds()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['room_type_id' => __('pms.room.errors.has_beds')]);
            }

            $isNew = ! $room->exists;
            $room->fill($validated)->save();

            if ($isNew) {
                Unit::create(['room_id' => $room->id, 'kind' => 'room', 'label' => $room->number]);
            } elseif ($room->wasChanged('number')) {
                $room->units()->where('kind', 'room')->firstOrFail()->update(['label' => $room->number]);
            }
        });

        return $room;
    }
}
