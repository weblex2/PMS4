<?php

use App\Models\House\Amenity;
use App\Models\House\Article;
use App\Models\House\ArticleGroup;
use App\Models\House\GuestCategory;
use App\Models\House\MealType;
use App\Models\House\Room;
use App\Models\House\RoomType;
use App\Models\House\TaxRate;
use App\Models\House\Unit;
use App\Models\House\UnitBlock;
use App\Models\NumberSequence;
use App\Models\User;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $amenity = Amenity::create(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
    $type = RoomType::create(['code' => 'SS', 'name_de' => 'Schlafsaal', 'name_en' => 'Dorm', 'max_occupancy' => 2, 'is_dorm' => true]);
    $room = Room::create(['number' => '101', 'room_type_id' => $type->id]);
    $unit = Unit::create(['room_id' => $room->id, 'kind' => 'bed', 'label' => '101-1']);
    $block = UnitBlock::create(['unit_id' => $unit->id, 'kind' => 'defective', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-12', 'reason' => 'Test']);
    $group = ArticleGroup::query()->firstOrFail();
    $article = Article::create(['name_de' => 'Wasser', 'name_en' => 'Water', 'article_group_id' => $group->id, 'unit' => 'piece', 'tax_rate_id' => TaxRate::query()->value('id')]);

    $this->records = [
        'amenities' => $amenity->id,
        'room-types' => $type->id,
        'rooms' => $room->id,
        'unit-blocks' => $block->id,
        'tax-rates' => TaxRate::query()->value('id'),
        'meal-types' => MealType::query()->value('id'),
        'guest-categories' => GuestCategory::query()->value('id'),
        'article-groups' => $group->id,
        'articles' => $article->id,
    ];
});

/** GET als angemeldeter Benutzer; 200-Seiten dürfen keine rohen Übersetzungsschlüssel zeigen. */
function pageStatus(User $user, string $path, string $locale): int
{
    app('auth')->forgetGuards();
    $response = test()->actingAs($user)->get($path);

    if ($response->getStatusCode() === 200) {
        $keys = implode('|', array_keys(require lang_path('de/pms.php')));
        preg_match_all("/\\bpms\\.(?:{$keys})\\.[a-z0-9_.]+/", $response->getContent(), $raw);
        expect($raw[0])->toBe([], "{$path} ({$locale})")
            ->and($response->getContent())->toContain('lang="'.$locale.'"');
    }

    return $response->getStatusCode();
}

it('opens every house page according to the start role', function (?string $role, bool $manages, bool $blocks, string $locale) {
    $factory = User::factory()->state(['locale' => $locale]);
    $user = $role
        ? $factory->withRoleIn($this->house, startRole($role))->create()
        : $factory->admin()->create();

    foreach ($this->records as $page => $id) {
        $writes = $page === 'unit-blocks' ? $blocks : $manages;
        $expected = $writes ? 200 : 403;

        expect(pageStatus($user, "/admin/{$page}", $locale))->toBe(200, "{$page} list")
            ->and(pageStatus($user, "/admin/{$page}/create", $locale))->toBe($expected, "{$page} create")
            ->and(pageStatus($user, "/admin/{$page}/{$id}/edit", $locale))->toBe($expected, "{$page} edit");
    }

    $sequence = NumberSequence::query()->value('id')
        ?? NumberSequence::create(['key' => 'test', 'scope' => 'shared'])->id;
    foreach (['', '/create', "/{$sequence}/edit"] as $suffix) {
        expect(pageStatus($user, '/admin/number-sequences'.$suffix, $locale))->toBe($role ? 403 : 200, "number-sequences{$suffix}");
    }
})->with([
    'Rezeption' => ['Rezeption', false, true],
    'Housekeeping' => ['Housekeeping', false, true],
    'Buchhaltung' => ['Buchhaltung', true, false],
    'Admin' => [null, true, true],
])->with(['de', 'en']);
