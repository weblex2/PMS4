<?php

it('schedules audit:prune every day at 03:15', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('audit:prune')
        ->expectsOutputToContain('15 3 * * *')
        ->assertSuccessful();
});

it('keeps the inspire command', function () {
    $this->artisan('inspire')->assertSuccessful();
});
