<?php

namespace App\Actions\Inventory;

use App\Models\House\Room;
use App\Models\House\Unit;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AddBed
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Legt genau ein Bett an (keine Sammel-Anlage).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, int $roomId, array $data): Unit
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $room = Room::query()->findOrFail($roomId);

        if (! $room->roomType->is_dorm) {
            throw ValidationException::withMessages(['label' => __('pms.room.errors.not_dorm')]);
        }

        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);

        $validated = Validator::make($data, [
            'label' => ['required', 'string', 'max:30',
                Rule::unique(Unit::class, 'label')->where('room_id', $room->id)->where('kind', 'bed')],
        ], [], ['label' => __('pms.bed.fields.label')])->validate();

        return DB::connection('house')->transaction(
            fn () => Unit::create(['room_id' => $room->id, 'kind' => 'bed', 'label' => $validated['label']])
        );
    }
}
