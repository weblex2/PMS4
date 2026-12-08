<?php

namespace App\Actions\Numbering;

use App\Models\House;
use App\Models\NumberSequence;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Anlegen und Ändern. Nach der ersten Vergabe sind key, house_id, reset und start_value fest,
 * und kein Wechsel zwischen firmenweit und je Haus darf Zähler neu beginnen lassen (T-03-21).
 */
final class SaveNumberSequence
{
    private const FIELDS = ['key', 'house_id', 'prefix', 'start_value', 'digits', 'reset', 'gapless', 'is_active'];

    private const LOCKED = ['key', 'house_id', 'reset', 'start_value'];

    private const PREFIX = '/\\A(?:[A-Za-z0-9\\-\\/_.]|\\{YEAR\\}|\\{YY\\})*\\z/';

    /**
     * Ohne id anlegen. Mit id ändern sich nur die Schlüssel, die in $data stehen (PATCH-Regel).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data, ?int $id = null): NumberSequence
    {
        NumberingGate::authorize($actor);

        return DB::transaction(fn () => $this->save($data, $id), 3);
    }

    /** @param array<string, mixed> $data */
    private function save(array $data, ?int $id): NumberSequence
    {
        $sequence = $id === null
            ? new NumberSequence(['house_id' => 0, 'prefix' => '', 'start_value' => 1, 'digits' => 4, 'reset' => 'never', 'gapless' => false, 'is_active' => true])
            : NumberSequence::query()->lockForUpdate()->findOrFail($id);

        $data = array_intersect_key($data, array_flip(self::FIELDS));
        // Ein leeres Präfix kommt über HTTP als null an.
        if (array_key_exists('prefix', $data)) {
            $data['prefix'] = trim((string) $data['prefix']);
        }

        $merged = array_merge($sequence->only(self::FIELDS), $data);
        if ($id === null) {
            $merged['key'] = $data['key'] ?? null;
        }
        if (in_array($merged['key'], NumberSequence::GAPLESS_KEYS, true) && ! array_key_exists('gapless', $data)) {
            $merged['gapless'] = true;
        }

        $values = $this->validate($merged, $id);

        if ($id !== null && $sequence->hasIssuedNumbers()) {
            foreach (self::LOCKED as $field) {
                if ($values[$field] !== $sequence->{$field}) {
                    $this->fail($field, 'issued_locked');
                }
            }
        }

        $this->guardScope($sequence, $values);

        $sequence->fill($values)->save();

        return $sequence;
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return array<string, mixed>
     */
    private function validate(array $merged, ?int $id): array
    {
        $values = Validator::make($merged, [
            'key' => ['required', 'string', 'max:30', 'regex:/\\A[a-z0-9_]+\\z/',
                Rule::unique(NumberSequence::class, 'key')->where('house_id', (int) $merged['house_id'])->ignore($id)],
            'house_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                if ((int) $value !== 0 && ! House::query()->whereKey($value)->exists()) {
                    $fail(__('pms.number_sequence.errors.unknown_house'));
                }
            }],
            'prefix' => ['present', 'string', 'max:30', 'regex:'.self::PREFIX],
            'start_value' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'digits' => ['required', 'integer', 'between:1,12'],
            'reset' => ['required', 'in:never,yearly'],
            'gapless' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ], [], __('pms.number_sequence.fields'))->validate();

        foreach (['house_id', 'start_value', 'digits'] as $field) {
            $values[$field] = (int) $values[$field];
        }
        foreach (['gapless', 'is_active'] as $field) {
            $values[$field] = (bool) $values[$field];
        }

        if ($values['reset'] === 'yearly' && ! str_contains($values['prefix'], '{YEAR}') && ! str_contains($values['prefix'], '{YY}')) {
            $this->fail('prefix', 'year_required');
        }
        if (in_array($values['key'], NumberSequence::GAPLESS_KEYS, true) && ! $values['gapless']) {
            $this->fail('gapless', 'gapless_required');
        }

        return $values;
    }

    /** @param array<string, mixed> $values */
    private function guardScope(NumberSequence $sequence, array $values): void
    {
        /** @var Collection<int, NumberSequence> $others */
        $others = NumberSequence::query()
            ->where('key', $values['key'])
            ->when($sequence->exists, fn ($query) => $query->whereKeyNot($sequence->id))
            ->lockForUpdate()
            ->get();

        $companyWide = $values['house_id'] === 0;
        $opposite = $others->filter(fn (NumberSequence $other) => ($other->house_id === 0) !== $companyWide);

        // Anlegen, Verschieben oder Aktivieren.
        $entering = ! $sequence->exists
            || $sequence->key !== $values['key']
            || $sequence->house_id !== $values['house_id']
            || (! $sequence->is_active && $values['is_active']);

        if ($entering && $opposite->contains(fn (NumberSequence $other) => $other->hasIssuedNumbers())) {
            $this->fail('house_id', $companyWide ? 'house_issued' : 'company_issued');
        }

        $deactivating = $sequence->exists && $sequence->is_active && ! $values['is_active'];

        if ($deactivating && ! $companyWide && $opposite->contains('is_active', true) && $sequence->hasIssuedNumbers()) {
            $this->fail('is_active', 'fallback_to_company');
        }
    }

    private function fail(string $field, string $error): never
    {
        throw ValidationException::withMessages([$field => __('pms.number_sequence.errors.'.$error)]);
    }
}
