<?php

use App\Actions\Houses\ProvisionHouseDatabase;
use App\Actions\Numbering\AllocateNumber;
use App\Actions\Numbering\DeleteNumberSequence;
use App\Actions\Numbering\ListNumberSequences;
use App\Actions\Numbering\SaveNumberSequence;
use App\Actions\Numbering\SeedHouseNumberSequences;
use App\Filament\Resources\NumberSequences\NumberSequenceResource;
use App\Filament\Resources\NumberSequences\Pages\CreateNumberSequence;
use App\Filament\Resources\NumberSequences\Pages\EditNumberSequence;
use App\Models\House;
use App\Models\NumberSequence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->house = House::factory()->create();
});

function saveSequence(array $data, ?int $id = null): NumberSequence
{
    return app(SaveNumberSequence::class)->handle(test()->admin, $data, $id);
}

function newSequence(array $data = []): NumberSequence
{
    return saveSequence($data + ['key' => 'voucher', 'house_id' => 0, 'prefix' => 'V-']);
}

function issue(NumberSequence $sequence): void
{
    DB::transaction(fn () => app(AllocateNumber::class)->handle($sequence, CarbonImmutable::parse('2027-01-01')));
}

function rejects(Closure $call, string $field): void
{
    try {
        $call();
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toContain($field);

        return;
    }
    test()->fail('Not rejected: '.$field);
}

it('legt mit Vorgaben an und ändert nur übergebene Felder', function () {
    $sequence = newSequence(['digits' => 6, 'start_value' => 5]);
    saveSequence(['prefix' => 'W-'], $sequence->id);

    expect($sequence->refresh()->only(['key', 'house_id', 'prefix', 'digits', 'start_value', 'reset', 'gapless', 'is_active']))
        ->toBe(['key' => 'voucher', 'house_id' => 0, 'prefix' => 'W-', 'digits' => 6, 'start_value' => 5, 'reset' => 'never', 'gapless' => false, 'is_active' => true]);
});

it('erlaubt nur aktiven Admins', function (Closure $user) {
    $actor = $user();
    $sequence = newSequence();

    expect(fn () => app(SaveNumberSequence::class)->handle($actor, ['prefix' => 'x'], $sequence->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteNumberSequence::class)->handle($actor, $sequence->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ListNumberSequences::class)->query($actor))->toThrow(AuthorizationException::class);
})->with([
    'Nicht-Admin' => [fn () => User::factory()->create()],
    'inaktiver Admin' => [fn () => User::factory()->admin()->create(['is_active' => false])],
]);

it('weist ungültige Werte ab', function (array $data, string $field) {
    rejects(fn () => newSequence($data), $field);
})->with([
    'key' => [['key' => 'Bad-Key'], 'key'],
    'doppelt' => [['key' => 'guest'], 'key'],
    'Haus fehlt' => [['house_id' => 999999], 'house_id'],
    'digits 0' => [['digits' => 0], 'digits'],
    'digits 13' => [['digits' => 13], 'digits'],
    'start 0' => [['start_value' => 0], 'start_value'],
    'Präfix Zeichen' => [['prefix' => 'A B'], 'prefix'],
    'Präfix Platzhalter' => [['prefix' => '{MONTH}'], 'prefix'],
    'jährlich ohne Jahr' => [['reset' => 'yearly'], 'prefix'],
    'invoice mit Lücken' => [['key' => 'invoice', 'gapless' => false], 'gapless'],
    'storno mit Lücken' => [['key' => 'storno', 'gapless' => false], 'gapless'],
]);

it('hält invoice lückenlos', function () {
    $sequence = newSequence(['key' => 'invoice', 'reset' => 'yearly', 'prefix' => '{YY}/']);

    expect($sequence->gapless)->toBeTrue();
    rejects(fn () => saveSequence(['gapless' => false], $sequence->id), 'gapless');
});

it('erlaubt ohne vergebene Nummer alles inklusive Löschen', function () {
    $sequence = newSequence();
    saveSequence(['key' => 'coupon', 'house_id' => $this->house->id, 'reset' => 'yearly', 'prefix' => '{YEAR}', 'start_value' => 9], $sequence->id);

    expect($sequence->refresh()->house_id)->toBe($this->house->id);
    app(DeleteNumberSequence::class)->handle($this->admin, $sequence->id);
    expect(NumberSequence::find($sequence->id))->toBeNull();
});

it('sperrt nach der ersten Vergabe Schlüsselfelder und Löschen', function () {
    $sequence = newSequence();
    issue($sequence);

    foreach (['key' => 'coupon', 'house_id' => $this->house->id, 'reset' => 'yearly', 'start_value' => 50] as $field => $value) {
        rejects(fn () => saveSequence([$field => $value, 'prefix' => '{YY}'], $sequence->id), $field);
    }
    rejects(fn () => app(DeleteNumberSequence::class)->handle($this->admin, $sequence->id), 'id');
    saveSequence(['prefix' => 'Z-', 'digits' => 8, 'key' => 'voucher', 'house_id' => 0], $sequence->id);

    expect($sequence->refresh()->prefix)->toBe('Z-')->and($sequence->digits)->toBe(8);
});

it('verhindert Haus-Kreise neben vergebenem firmenweiten Kreis', function () {
    $inactive = newSequence(['house_id' => $this->house->id, 'is_active' => false]);
    $other = newSequence(['key' => 'coupon', 'house_id' => $this->house->id]);
    issue(newSequence());
    issue(newSequence(['key' => 'card']));

    rejects(fn () => newSequence(['house_id' => House::factory()->create()->id]), 'house_id');
    rejects(fn () => saveSequence(['is_active' => true], $inactive->id), 'house_id');
    rejects(fn () => saveSequence(['key' => 'card'], $other->id), 'house_id');
});

it('verhindert firmenweite Kreise neben vergebenem Haus-Kreis', function () {
    $own = newSequence(['house_id' => $this->house->id]);
    $inactive = newSequence(['is_active' => false]);
    issue($own);
    $second = newSequence(['key' => 'coupon', 'house_id' => House::factory()->create()->id]);
    issue(newSequence(['key' => 'card', 'house_id' => $this->house->id]));

    rejects(fn () => saveSequence(['is_active' => true], $inactive->id), 'house_id');
    rejects(fn () => saveSequence(['key' => 'card', 'house_id' => 0], $second->id), 'house_id');
    rejects(fn () => newSequence(['key' => 'card']), 'house_id');
});

it('lässt einen vergebenen Haus-Kreis nicht auf den aktiven firmenweiten zurückfallen', function () {
    $company = newSequence();
    $own = newSequence(['house_id' => $this->house->id]);
    issue($own);

    rejects(fn () => saveSequence(['is_active' => false], $own->id), 'is_active');
    saveSequence(['is_active' => false], $company->id);
    saveSequence(['is_active' => false], $own->id);
    expect($own->refresh()->is_active)->toBeFalse();
});

it('erlaubt beide Wechsel ohne vergebene Nummern', function () {
    $company = newSequence();
    $own = newSequence(['house_id' => $this->house->id]);
    saveSequence(['is_active' => false], $own->id);
    saveSequence(['is_active' => true], $own->id);
    saveSequence(['house_id' => House::factory()->create()->id], $company->id);

    expect($company->refresh()->house_id)->not->toBe(0);
});

it('belegt ein Haus vor und lässt Vorhandenes unverändert', function () {
    newSequence(['key' => 'reservation', 'prefix' => 'ALL-']);
    newSequence(['key' => 'storno', 'house_id' => $this->house->id, 'prefix' => 'X-', 'is_active' => false]);

    app(SeedHouseNumberSequences::class)->handle($this->house);
    app(SeedHouseNumberSequences::class)->handle($this->house);

    $rows = NumberSequence::where('house_id', $this->house->id)->orderBy('key')->get();
    expect($rows->pluck('key')->all())->toBe(['invoice', 'storno'])
        ->and($rows->pluck('prefix')->all())->toBe(['R{YEAR}-', 'X-'])
        ->and($rows[0]->reset)->toBe('yearly')
        ->and($rows[0]->gapless)->toBeTrue()
        ->and($rows[1]->is_active)->toBeFalse();
});

it('belegt beim Anlegen der Haus-DB vor', function () {
    app(ProvisionHouseDatabase::class)->handle($this->house);

    expect(NumberSequence::where('house_id', $this->house->id)->orderBy('key')->pluck('key')->all())
        ->toBe(['invoice', 'reservation', 'storno']);
});

it('zeigt die Oberfläche nur Admins', function () {
    $url = NumberSequenceResource::getUrl('index');

    $this->actingAs($this->admin)->get($url)->assertOk();
    $this->actingAs(User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create())->get($url)->assertForbidden();
});

it('pflegt Kreise über die Oberfläche und kehrt zur Übersicht zurück', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateNumberSequence::class)
        ->fillForm(['key' => 'voucher', 'house_id' => 0, 'prefix' => 'V-'])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(NumberSequenceResource::getUrl('index'));

    $sequence = NumberSequence::where('key', 'voucher')->firstOrFail();
    issue($sequence);

    Livewire::test(EditNumberSequence::class, ['record' => $sequence->id])
        ->assertFormFieldIsDisabled('key')
        ->fillForm(['prefix' => 'A B'])
        ->call('save')
        ->assertHasFormErrors(['prefix'])
        ->fillForm(['prefix' => 'W-'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(NumberSequenceResource::getUrl('index'));

    expect($sequence->refresh()->prefix)->toBe('W-');
});
