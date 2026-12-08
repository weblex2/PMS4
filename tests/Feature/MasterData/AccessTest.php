<?php

use App\Exceptions\HouseUnavailable;
use App\Models\User;
use App\Support\CurrentHouse;
use App\Support\MasterData\HouseGate;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->gate = app(HouseGate::class);
});

it('lets a user pass with one of the named rights', function () {
    $user = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    $this->gate->authorize($user, $this->house->id, 'masterdata.manage', 'masterdata.view');
})->throwsNoExceptions();

it('rejects a user without the right', function () {
    $user = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    $this->gate->authorize($user, $this->house->id, 'masterdata.manage');
})->throws(AuthorizationException::class);

it('rejects a house that is not the current one, even for admins', function () {
    $other = readyHouse('B');
    enterTestHouse($other);

    $this->gate->authorize(User::factory()->admin()->create(), $this->house->id, 'masterdata.manage');
})->throws(AuthorizationException::class);

it('reports an unavailable house database', function () {
    app()->instance(CurrentHouse::class, new CurrentHouse($this->house, false));

    $this->gate->authorize(User::factory()->admin()->create(), $this->house->id, 'masterdata.manage');
})->throws(HouseUnavailable::class);
