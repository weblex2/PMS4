<?php

use App\Models\House;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the house_user pivot table', function () {
    expect(Schema::hasTable('house_user'))->toBeTrue()
        ->and(Schema::hasColumns('house_user', ['house_id', 'user_id', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasColumn('house_user', 'id'))->toBeFalse();
});

it('rejects a duplicate assignment', function () {
    $house = House::factory()->create();
    $user = User::factory()->create();

    DB::table('house_user')->insert(['house_id' => $house->id, 'user_id' => $user->id]);
    DB::table('house_user')->insert(['house_id' => $house->id, 'user_id' => $user->id]);
})->throws(QueryException::class);

it('rejects unknown houses', function () {
    $user = User::factory()->create();

    DB::table('house_user')->insert(['house_id' => 999999, 'user_id' => $user->id]);
})->throws(QueryException::class);

it('removes assignments when the house is deleted', function () {
    $house = House::factory()->create();
    $user = User::factory()->create();
    DB::table('house_user')->insert(['house_id' => $house->id, 'user_id' => $user->id]);

    $house->delete();

    expect(DB::table('house_user')->count())->toBe(0);
});

it('removes assignments when the user is deleted', function () {
    $house = House::factory()->create();
    $user = User::factory()->create();
    DB::table('house_user')->insert(['house_id' => $house->id, 'user_id' => $user->id]);

    $user->delete();

    expect(DB::table('house_user')->count())->toBe(0);
});
