<?php

namespace App\Filament\Concerns;

use App\Support\CurrentHouse;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Rechte der Stammdaten-Resources. Überschrieben werden die Response-Methoden:
 * alle can*-Methoden leiten sich daraus ab, ohne Policy wäre sonst alles erlaubt.
 */
trait HouseMasterDataAccess
{
    public static function getViewAnyAuthorizationResponse(): Response
    {
        return self::houseRight('masterdata.view');
    }

    public static function getViewAuthorizationResponse(Model $record): Response
    {
        return self::houseRight('masterdata.view');
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return self::houseRight('masterdata.manage');
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return self::houseRight('masterdata.manage');
    }

    // Kein Löschen: Stammdaten werden nur deaktiviert.
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function getForceDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getForceDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function getRestoreAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getRestoreAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function getReplicateAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getReorderAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    /** Eines der genannten Rechte genügt. */
    private static function houseRight(string ...$anyOf): Response
    {
        $user = auth()->user();
        $current = app(CurrentHouse::class);

        return $user && $current->house && $current->available
            && app(EffectivePermissions::class)->canAny($user, $current->house->id, array_values($anyOf))
                ? Response::allow()
                : Response::deny();
    }
}
