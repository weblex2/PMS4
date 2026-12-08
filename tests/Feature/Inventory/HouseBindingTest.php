<?php

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\Amenities\AmenityResource;
use App\Filament\Resources\Amenities\Pages\CreateAmenity;
use App\Filament\Resources\Amenities\Pages\EditAmenity;
use App\Filament\Resources\Amenities\Pages\ListAmenities;
use App\Models\House\Amenity;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->a = readyHouse('A');
    $this->b = readyHouse('B');
    foreach ([$this->b, $this->a] as $house) {
        enterTestHouse($house);
        $this->amenity = Amenity::create(['name_de' => "Balkon {$house->name}", 'name_en' => 'Balcony']);
    }
    $this->actingAs(User::factory()->admin()->create());
});

function amenitiesOfHouse(): array
{
    return DB::connection('house')->table('amenities')->get(['name_de', 'is_active'])
        ->map(fn ($r) => [$r->name_de, (int) $r->is_active])->all();
}

it('rejects saving an edit page after the house was switched', function () {
    $page = Livewire::test(EditAmenity::class, ['record' => $this->amenity->id])->fillForm(['name_de' => 'Neu']);
    enterTestHouse($this->b);

    $page->call('save')->assertStatus(409);

    expect(amenitiesOfHouse())->toBe([['Balkon B', 1]]);
});

it('rejects creating after the house was switched', function () {
    $page = Livewire::test(CreateAmenity::class)->fillForm(['name_de' => 'Neu', 'name_en' => 'New']);
    enterTestHouse($this->b);

    $page->call('create')->assertStatus(409);

    expect(amenitiesOfHouse())->toBe([['Balkon B', 1]]);
});

it('rejects a table action after the house was switched', function () {
    $page = Livewire::test(ListAmenities::class);
    enterTestHouse($this->b);

    $page->call('mountAction', 'toggleActive', [], ['table' => true, 'recordKey' => (string) $this->amenity->id])
        ->assertStatus(409);

    expect(amenitiesOfHouse())->toBe([['Balkon B', 1]]);
});

it('does not let the client change the bound house', function () {
    Livewire::test(ListAmenities::class)->set('boundHouseId', $this->b->id);
})->throws(CannotUpdateLockedPropertyException::class);

it('leads from record and create urls to the overview when switching the house', function (string $from, string $to) {
    $this->from($from)->post(route('pms.house.switch'), ['house_id' => $this->b->id])->assertRedirect($to);
})->with([
    ['/admin/amenities/1/edit', '/admin/amenities'],
    ['/admin/amenities/create', '/admin/amenities'],
    ['/admin/amenities?page=2', '/admin/amenities?page=2'],
    ['/admin/users/1/edit', '/admin/users/1/edit'],
]);

it('serves every amenity page over http', function () {
    $this->withSession(['house_id' => $this->a->id]);

    $this->get('/admin/amenities')->assertOk()->assertSee('Balkon A')->assertSee('Stammdaten');
    $this->get('/admin/amenities/create')->assertOk();
    $this->get("/admin/amenities/{$this->amenity->id}/edit")->assertOk();
});

it('shows a translated 409 page with a link to the overview', function () {
    $html = view('errors.409', ['exception' => new Symfony\Component\HttpKernel\Exception\HttpException(409, AmenityResource::getUrl('index'))])->render();

    expect($html)->toContain('Haus wurde gewechselt')->toContain('href="'.AmenityResource::getUrl('index').'"');
});

it('binds every page and relation manager of a house resource', function () {
    $resources = array_filter(
        Filament::getPanel('admin')->getResources(),
        fn (string $resource) => str_starts_with($resource::getModel(), 'App\\Models\\House\\'),
    );
    expect($resources)->toContain(AmenityResource::class);

    foreach ($resources as $resource) {
        expect(class_uses_recursive($resource))->toContain(HouseMasterDataAccess::class);
        $classes = [...array_map(fn ($page) => $page->getPage(), array_values($resource::getPages())), ...array_values($resource::getRelations())];
        foreach ($classes as $class) {
            expect(class_uses_recursive($class))->toContain(BoundToHouse::class);
        }
    }
});
