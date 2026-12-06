<?php

use App\Models\House;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

it('returns a belongs-to-many relation', function () {
    expect(User::factory()->make()->houses())->toBeInstanceOf(BelongsToMany::class);
});

it('assigns a user to several houses with timestamps', function () {
    $user = User::factory()->create();
    [$a, $b] = House::factory()->count(2)->create();

    $user->houses()->attach([$a->id, $b->id]);

    expect($user->houses()->count())->toBe(2)
        ->and($user->houses()->first()->pivot->created_at)->not->toBeNull();
});

it('checks house membership by model and by id', function () {
    $user = User::factory()->create();
    $mine = House::factory()->create();
    $other = House::factory()->create();
    $user->houses()->attach($mine);

    expect($user->hasHouse($mine))->toBeTrue()
        ->and($user->hasHouse($mine->id))->toBeTrue()
        ->and($user->hasHouse($other))->toBeFalse()
        ->and($user->hasHouse($other->id))->toBeFalse();
});
