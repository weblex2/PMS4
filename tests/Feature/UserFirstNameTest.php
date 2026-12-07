<?php

use App\Filament\Pages\Auth\EditProfile;
use App\Models\User;
use Livewire\Livewire;

it('zeigt Vorname und Nachname zusammen an', function () {
    expect(User::factory()->make(['first_name' => 'Erika', 'name' => 'Muster'])->getFilamentName())->toBe('Erika Muster')
        ->and(User::factory()->make(['first_name' => null, 'name' => 'Muster'])->getFilamentName())->toBe('Muster');
});

it('speichert den Vornamen im Profil', function () {
    $user = User::factory()->create(['name' => 'Muster']);
    $this->actingAs($user);

    Livewire::test(EditProfile::class)->fillForm(['first_name' => 'Erika'])->call('save')->assertHasNoFormErrors();

    expect($user->refresh()->first_name)->toBe('Erika');
});

it('verlangt den Vornamen im Profil', function () {
    $this->actingAs(User::factory()->create(['first_name' => null]));

    Livewire::test(EditProfile::class)->call('save')->assertHasFormErrors(['first_name' => 'required']);
});
