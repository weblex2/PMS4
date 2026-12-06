<?php

use App\Models\House;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

it('returns a belongs-to-many relation', function () {
    expect(House::factory()->make()->users())->toBeInstanceOf(BelongsToMany::class);
});

it('lists the users of a house', function () {
    $house = House::factory()->create();
    [$a, $b] = User::factory()->count(2)->create();
    $house->users()->attach([$a->id, $b->id]);

    expect($house->users()->pluck('users.id')->sort()->values()->all())
        ->toBe(collect([$a->id, $b->id])->sort()->values()->all());
});

it('is the inverse of user houses', function () {
    $house = House::factory()->create();
    $user = User::factory()->create();
    $user->houses()->attach($house);

    expect($house->users->pluck('id')->all())->toBe([$user->id]);
});
