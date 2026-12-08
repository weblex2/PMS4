<?php

namespace App\Actions\Inventory;

use App\Models\House\Unit;
use App\Models\House\UnitBlock;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SaveUnitBlock
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, array $data, ?int $id = null): UnitBlock
    {
        $this->gate->authorize($actor, $houseId, 'units.block');

        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        $present = $id === null ? ['required'] : ['sometimes', 'required'];

        return DB::connection('house')->transaction(function () use ($data, $id, $present) {
            $block = $id === null ? new UnitBlock : UnitBlock::query()->lockForUpdate()->findOrFail($id);

            $validated = Validator::make($data, [
                'unit_id' => [...$present, 'integer', Rule::exists(Unit::class, 'id')],
                'kind' => [...$present, Rule::in(['defective', 'out_of_service'])],
                'starts_on' => [...$present, 'date_format:Y-m-d'],
                'ends_on' => [...$present, 'date_format:Y-m-d'],
                'reason' => [...$present, 'string', 'max:500'],
            ], [], [
                'unit_id' => __('pms.unit_block.fields.unit'),
                'kind' => __('pms.unit_block.fields.kind'),
                'starts_on' => __('pms.unit_block.fields.starts_on'),
                'ends_on' => __('pms.unit_block.fields.ends_on'),
                'reason' => __('pms.unit_block.fields.reason'),
            ])->validate();

            $block->fill($validated);

            // Feldübergreifend gegen den zusammengeführten Stand.
            [$from, $to] = [$block->starts_on->toDateString(), $block->ends_on->toDateString()];

            if ($to <= $from) {
                throw ValidationException::withMessages(['ends_on' => __('pms.unit_block.errors.end_before_start')]);
            }

            // Die Unit-Zeile sperren: gleichzeitige Sperren derselben Unit laufen nacheinander.
            Unit::query()->lockForUpdate()->findOrFail($block->unit_id);

            $overlaps = UnitBlock::query()
                ->where('unit_id', $block->unit_id)
                ->when($block->exists, fn ($query) => $query->whereKeyNot($block->id))
                ->overlapping($from, $to)
                ->lockForUpdate()
                ->exists();

            if ($overlaps) {
                throw ValidationException::withMessages(['starts_on' => __('pms.unit_block.errors.overlap')]);
            }

            $block->save();

            return $block;
        });
    }
}
