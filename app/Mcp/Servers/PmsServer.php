<?php

namespace App\Mcp\Servers;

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
use Laravel\Mcp\Server;

/** Zweite Hülle um dieselben Actions wie REST und Oberfläche. */
class PmsServer extends Server
{
    protected string $name = 'PMS';

    protected string $version = '1.0.0';

    protected string $instructions = 'Property management system for hotels and hostels. All tools act with the rights of the token user.';

    // Alle Tools auf der ersten Seite; der Vendor deckelt sonst bei 50.
    public int $maxPaginationLength = 100;

    public int $defaultPaginationLength = 100;

    protected array $tools = [
        Whoami::class,
        ListHouses::class,
        GetHouse::class,
        CreateHouse::class,
        UpdateHouse::class,
        SetHouseActive::class,
        ListUsers::class,
        GetUser::class,
        CreateUser::class,
        UpdateUser::class,
        SetUserActive::class,
        ListHouseUsers::class,
        GetUserRights::class,
        SetUserRoles::class,
        SetUserRight::class,
        ListRoles::class,
        ListUnitBlocks::class,
        SaveUnitBlock::class,
        DeleteUnitBlock::class,
        ListAmenities::class,
        SaveAmenity::class,
        ListGuestCategories::class,
        SaveGuestCategory::class,
        ListMealTypes::class,
        SaveMealType::class,
        ListArticleGroups::class,
        SaveArticleGroup::class,
        ListArticles::class,
        SaveArticle::class,
        ListTaxRates::class,
        SaveTaxRate::class,
        SetTaxRateValue::class,
        DeleteTaxRateValue::class,
        ListRoomTypes::class,
        SaveRoomType::class,
        ListRooms::class,
        SaveRoom::class,
        AddBed::class,
        ListUnits::class,
        UpdateUnit::class,
        ListNumberSequences::class,
        SaveNumberSequence::class,
        DeleteNumberSequence::class,
        ListTranslations::class,
        SetTranslation::class,
        ResetTranslation::class,
        ListLanguages::class,
        SaveLanguage::class,
    ];
}
