<?php

use App\Filament\Resources\Houses\Pages\CreateHouse;
use App\Filament\Resources\Houses\Pages\EditHouse;
use App\Filament\Resources\Houses\Pages\ListHouses;
use App\Models\House;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
});

function houseFormData(array $override = []): array
{
    return array_merge([
        'name' => 'Hotel Alpen',
        'street' => 'Hauptstr. 1',
        'zip' => '6020',
        'city' => 'Innsbruck',
        'country' => 'AT',
        'tax_number' => '12/345/6789',
        'vat_id' => 'atu12345678',
        'currency' => 'EUR',
        'timezone' => 'Europe/Vienna',
        'check_in_time' => '14:00',
        'check_out_time' => '10:00',
    ], $override);
}

it('lets admins open list, create and edit pages', function () {
    $house = House::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin/houses')->assertOk()->assertSee('Häuser')->assertSee('Verwaltung');
    $this->get('/admin/houses/create')->assertOk();
    $this->get("/admin/houses/{$house->id}/edit")->assertOk();
});

it('denies non-admin roles', function (string $role) {
    $house = House::factory()->create();
    $this->actingAs(User::factory()->withRoleIn(House::factory()->create(), startRole($role))->create());

    $this->get('/admin/houses')->assertForbidden();
    $this->get('/admin/houses/create')->assertForbidden();
    $this->get("/admin/houses/{$house->id}/edit")->assertForbidden();
    $this->get('/admin')->assertDontSee('/admin/houses');
})->with(['Rezeption', 'Housekeeping', 'Buchhaltung']);

it('creates a house with all master data', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateHouse::class)
        ->fillForm(houseFormData())
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Haus angelegt');

    $house = House::query()->where('name', 'Hotel Alpen')->firstOrFail();
    expect($house->vat_id)->toBe('ATU12345678')
        ->and($house->country)->toBe('AT')
        ->and($house->timezone)->toBe('Europe/Vienna');
});

it('shows validation errors on the form', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateHouse::class)
        ->fillForm(houseFormData(['vat_id' => 'XX1', 'name' => '']))
        ->call('create')
        ->assertHasFormErrors(['name', 'vat_id']);

    $errors = Livewire::test(CreateHouse::class)
        ->fillForm(houseFormData(['vat_id' => 'XX1']))
        ->call('create')
        ->errors();
    expect($errors->get('data.vat_id'))->toContain('Bitte geben Sie eine gültige USt-IdNr. ein, z. B. DE123456789.');
    expect(House::query()->count())->toBe(0);
});

it('keeps the house inactive and notifies when provisioning fails', function () {
    config(['pms.auto_provision' => true]);
    // HouseDatabase ist final und nicht mockbar: ungültiger Präfix lässt die Bereitstellung scheitern.
    $prefix = config('pms.house_db_prefix');
    config(['pms.house_db_prefix' => 'Bad-']);
    $this->actingAs(User::factory()->admin()->create());

    $component = Livewire::test(CreateHouse::class)
        ->fillForm(houseFormData())
        ->call('create');
    config(['pms.house_db_prefix' => $prefix]);

    $house = House::query()->where('name', 'Hotel Alpen')->firstOrFail();
    expect($house->is_active)->toBeFalse();

    $component->assertNotified(
        Notification::make()->title('Haus konnte nicht angelegt werden')->danger()
            ->body('Die Datenbank für das Haus konnte nicht eingerichtet werden. Bitte informieren Sie einen Administrator.')
            ->persistent()
    )->assertRedirect(EditHouse::getUrl(['record' => $house]));
});

it('updates a house via the action', function () {
    $house = House::factory()->create(['city' => 'Alt']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditHouse::class, ['record' => $house->getRouteKey()])
        ->fillForm(['city' => 'Neu'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Haus gespeichert');

    expect($house->fresh()->city)->toBe('Neu');
});

it('offers no delete action', function () {
    $house = House::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditHouse::class, ['record' => $house->getRouteKey()])
        ->assertActionDoesNotExist('delete');
    Livewire::test(ListHouses::class)->assertTableActionDoesNotExist('delete');
});

it('uses the documented create defaults', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateHouse::class)
        ->assertFormSet([
            'country' => 'DE',
            'currency' => 'EUR',
            'timezone' => 'Europe/Berlin',
            'check_in_time' => '15:00',
            'check_out_time' => '11:00',
            'is_active' => true,
        ]);
});

it('rejects svg and accepts png logos', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateHouse::class)
        ->fillForm(houseFormData(['logo_path' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')]))
        ->call('create')
        ->assertHasFormErrors(['logo_path']);

    Livewire::test(CreateHouse::class)
        ->fillForm(houseFormData(['logo_path' => UploadedFile::fake()->image('logo.png')]))
        ->call('create')
        ->assertHasNoFormErrors();

    $house = House::query()->firstOrFail();
    expect($house->logo_path)->toStartWith('houses/logos/');
    Storage::disk('public')->assertExists($house->logo_path);
});

it('renders english labels for en users', function () {
    $this->actingAs(User::factory()->admin()->create(['locale' => 'en']));

    $this->get('/admin/houses')->assertOk()->assertSee('Houses – PMS', false)->assertSee('Create house');
});
