<?php

use App\Actions\Houses\SwitchHouse;
use App\Models\House;
use App\Models\User;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    app('translator')->addLines([
        'pms.switcher.notifications.switched.title' => 'Haus gewechselt',
        'pms.switcher.notifications.switched.body' => ':name',
        'pms.switcher.notifications.denied.title' => 'Kein Zugriff',
        'pms.switcher.notifications.denied.body' => 'Kein Zugriff auf dieses Haus.',
    ], 'de');
    app('translator')->addLines([
        'pms.switcher.notifications.switched.title' => 'House switched',
        'pms.switcher.notifications.switched.body' => ':name',
        'pms.switcher.notifications.denied.title' => 'No access',
        'pms.switcher.notifications.denied.body' => 'No access to this house.',
    ], 'en');
});

function notificationTitles(): array
{
    return collect(app(NotificationMailbox::class)->pull())->pluck('title')->all();
}

it('switches a non-admin to an assigned house', function () {
    [$a, $b] = House::factory()->count(2)->create();
    $user = User::factory()->create();
    $user->houses()->attach([$a->id, $b->id]);

    $this->actingAs($user)->from('/admin')->withSession(['house_id' => $a->id])
        ->post('/admin/house/switch', ['house_id' => $b->id])
        ->assertRedirect('/admin');

    expect(session('house_id'))->toBe($b->id)
        ->and(notificationTitles())->toContain('Haus gewechselt');
});

it('rejects a foreign house', function () {
    [$a, $c] = House::factory()->count(2)->create();
    $user = User::factory()->create();
    $user->houses()->attach($a->id);

    $this->actingAs($user)->withSession(['house_id' => $a->id])
        ->post('/admin/house/switch', ['house_id' => $c->id])
        ->assertRedirect();

    expect(session('house_id'))->toBe($a->id)
        ->and(notificationTitles())->toContain('Kein Zugriff');
});

it('lets an admin without assignment switch to an active house', function () {
    $house = House::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post('/admin/house/switch', ['house_id' => $house->id])->assertRedirect();

    expect(session('house_id'))->toBe($house->id);
});

it('rejects inactive and unknown houses even for admins', function () {
    $a = House::factory()->create();
    $off = House::factory()->create(['is_active' => false]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->withSession(['house_id' => $a->id])
        ->post('/admin/house/switch', ['house_id' => $off->id])->assertRedirect();
    expect(session('house_id'))->toBe($a->id);

    $this->post('/admin/house/switch', ['house_id' => 999999])->assertRedirect();
    expect(session('house_id'))->toBe($a->id);
});

it('validates house_id', function () {
    $a = House::factory()->create();
    $user = User::factory()->create();
    $user->houses()->attach($a->id);

    $this->actingAs($user)->withSession(['house_id' => $a->id])
        ->post('/admin/house/switch', ['house_id' => 'abc'])
        ->assertSessionHasErrors('house_id');
    $this->post('/admin/house/switch', [])->assertSessionHasErrors('house_id');

    expect(session('house_id'))->toBe($a->id);
});

it('redirects guests to login and forbids inactive users', function () {
    $this->post('/admin/house/switch', ['house_id' => 1])->assertRedirect('/admin/login');

    $user = User::factory()->inactive()->create();
    $this->actingAs($user)->post('/admin/house/switch', ['house_id' => 1])->assertForbidden();
});

it('notifies in the user locale', function () {
    [$a, $c] = House::factory()->count(2)->create();
    $user = User::factory()->create(['locale' => 'en']);
    $user->houses()->attach($a->id);

    $this->actingAs($user)->post('/admin/house/switch', ['house_id' => $a->id]);
    expect(notificationTitles())->toContain('House switched');

    $this->post('/admin/house/switch', ['house_id' => $c->id]);
    expect(notificationTitles())->toContain('No access');
});

it('throws from the action for a foreign house', function () {
    $c = House::factory()->create();
    $user = User::factory()->create();

    app(SwitchHouse::class)->handle($user, $c->id);
})->throws(AuthorizationException::class);
