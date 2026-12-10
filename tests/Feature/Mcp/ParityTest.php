<?php

use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\Houses\CreateHouse;
use App\Mcp\Tools\Houses\GetHouse;
use App\Mcp\Tools\Houses\ListHouses;
use App\Mcp\Tools\Houses\SetHouseActive;
use App\Mcp\Tools\Houses\UpdateHouse;
use App\Mcp\Tools\I18n\ListLanguages;
use App\Mcp\Tools\I18n\ListTranslations;
use App\Mcp\Tools\I18n\ResetTranslation;
use App\Mcp\Tools\I18n\SaveLanguage;
use App\Mcp\Tools\I18n\SetTranslation;
use App\Mcp\Tools\Inventory\AddBed;
use App\Mcp\Tools\Inventory\DeleteUnitBlock;
use App\Mcp\Tools\Inventory\ListRooms;
use App\Mcp\Tools\Inventory\ListRoomTypes;
use App\Mcp\Tools\Inventory\ListUnitBlocks;
use App\Mcp\Tools\Inventory\ListUnits;
use App\Mcp\Tools\Inventory\SaveRoom;
use App\Mcp\Tools\Inventory\SaveRoomType;
use App\Mcp\Tools\Inventory\SaveUnitBlock;
use App\Mcp\Tools\Inventory\UpdateUnit;
use App\Mcp\Tools\MasterData\DeleteTaxRateValue;
use App\Mcp\Tools\MasterData\ListAmenities;
use App\Mcp\Tools\MasterData\ListArticleGroups;
use App\Mcp\Tools\MasterData\ListArticles;
use App\Mcp\Tools\MasterData\ListGuestCategories;
use App\Mcp\Tools\MasterData\ListMealTypes;
use App\Mcp\Tools\MasterData\ListTaxRates;
use App\Mcp\Tools\MasterData\SaveAmenity;
use App\Mcp\Tools\MasterData\SaveArticle;
use App\Mcp\Tools\MasterData\SaveArticleGroup;
use App\Mcp\Tools\MasterData\SaveGuestCategory;
use App\Mcp\Tools\MasterData\SaveMealType;
use App\Mcp\Tools\MasterData\SaveTaxRate;
use App\Mcp\Tools\MasterData\SetTaxRateValue;
use App\Mcp\Tools\Numbering\DeleteNumberSequence;
use App\Mcp\Tools\Numbering\ListNumberSequences;
use App\Mcp\Tools\Numbering\SaveNumberSequence;
use App\Mcp\Tools\Rights\GetUserRights;
use App\Mcp\Tools\Rights\ListHouseUsers;
use App\Mcp\Tools\Rights\ListRoles;
use App\Mcp\Tools\Rights\SetUserRight;
use App\Mcp\Tools\Rights\SetUserRoles;
use App\Mcp\Tools\Users\CreateUser;
use App\Mcp\Tools\Users\GetUser;
use App\Mcp\Tools\Users\ListUsers;
use App\Mcp\Tools\Users\SetUserActive;
use App\Mcp\Tools\Users\UpdateUser;
use App\Mcp\Tools\Users\Whoami;
use Illuminate\Support\Facades\Route;

/** Jede neue api/v1-Route braucht hier eine Zeile (siehe .planning/API-MCP-KONVENTION.md). */
const PARITY = [
    'GET me' => Whoami::class,
    // Hauswahl: REST per X-House-Id, MCP per Argument; die Stammdaten liefert get-house.
    'GET houses/current' => GetHouse::class,
    'GET houses' => ListHouses::class,
    'POST houses' => CreateHouse::class,
    'GET houses/{id}' => GetHouse::class,
    'PATCH houses/{id}' => UpdateHouse::class,
    'PUT houses/{id}/active' => SetHouseActive::class,
    'GET users' => ListUsers::class,
    'POST users' => CreateUser::class,
    'GET users/{id}' => GetUser::class,
    'PATCH users/{id}' => UpdateUser::class,
    'PUT users/{id}/active' => SetUserActive::class,
    'GET house-users' => ListHouseUsers::class,
    'GET house-users/{id}/rights' => GetUserRights::class,
    'PUT house-users/{id}/roles' => SetUserRoles::class,
    'PUT house-users/{id}/rights/{permission}' => SetUserRight::class,
    'GET roles' => ListRoles::class,
    'GET amenities' => ListAmenities::class,
    'POST amenities' => SaveAmenity::class,
    'PATCH amenities/{id}' => SaveAmenity::class,
    'GET room-types' => ListRoomTypes::class,
    'POST room-types' => SaveRoomType::class,
    'PATCH room-types/{id}' => SaveRoomType::class,
    'GET rooms' => ListRooms::class,
    'POST rooms' => SaveRoom::class,
    'PATCH rooms/{id}' => SaveRoom::class,
    'POST rooms/{id}/beds' => AddBed::class,
    'GET units' => ListUnits::class,
    'PATCH units/{id}' => UpdateUnit::class,
    'GET tax-rates' => ListTaxRates::class,
    'POST tax-rates' => SaveTaxRate::class,
    'PATCH tax-rates/{id}' => SaveTaxRate::class,
    'PUT tax-rates/{id}/values' => SetTaxRateValue::class,
    'DELETE tax-rates/{id}/values/{valueId}' => DeleteTaxRateValue::class,
    'GET meal-types' => ListMealTypes::class,
    'POST meal-types' => SaveMealType::class,
    'PATCH meal-types/{id}' => SaveMealType::class,
    'GET article-groups' => ListArticleGroups::class,
    'POST article-groups' => SaveArticleGroup::class,
    'PATCH article-groups/{id}' => SaveArticleGroup::class,
    'GET articles' => ListArticles::class,
    'POST articles' => SaveArticle::class,
    'PATCH articles/{id}' => SaveArticle::class,
    'GET guest-categories' => ListGuestCategories::class,
    'POST guest-categories' => SaveGuestCategory::class,
    'PATCH guest-categories/{id}' => SaveGuestCategory::class,
    'GET unit-blocks' => ListUnitBlocks::class,
    'POST unit-blocks' => SaveUnitBlock::class,
    'PATCH unit-blocks/{id}' => SaveUnitBlock::class,
    'DELETE unit-blocks/{id}' => DeleteUnitBlock::class,
    'GET number-sequences' => ListNumberSequences::class,
    'POST number-sequences' => SaveNumberSequence::class,
    'PATCH number-sequences/{id}' => SaveNumberSequence::class,
    'DELETE number-sequences/{id}' => DeleteNumberSequence::class,
    // Schlüssel stehen im Body (Gruppen mit "/", Schlüssel mit Punkten).
    'GET translations' => ListTranslations::class,
    'PUT translations' => SetTranslation::class,
    'POST translations/reset' => ResetTranslation::class,
    'GET languages' => ListLanguages::class,
    'POST languages' => SaveLanguage::class,
    'PATCH languages/{id}' => SaveLanguage::class,
];

function registeredTools(): array
{
    return (new ReflectionClass(PmsServer::class))->getDefaultProperties()['tools'];
}

it('ordnet jeder api/v1-Route ein Tool zu', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn ($route) => collect($route->methods())->reject(fn ($method) => $method === 'HEAD')
            ->map(fn ($method) => $method.' '.substr($route->uri(), strlen('api/v1/'))));

    expect($routes->sort()->values()->all())->toBe(collect(PARITY)->keys()->sort()->values()->all());
});

it('registriert genau die zugeordneten Tools', function () {
    expect(collect(registeredTools())->sort()->values()->all())
        ->toBe(collect(PARITY)->unique()->sort()->values()->all());
});
