<?php

namespace App\Mcp\Tools;

use App\Exceptions\HouseRemovalNeedsConfirmation;
use App\Exceptions\HouseUnavailable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * Basis aller Tools: Unterklassen implementieren `execute(Request $request, ...)`, Abhängigkeiten
 * werden injiziert. Die Fehlerbehandlung liegt nur hier, denn laravel/mcp gäbe bei APP_DEBUG
 * den Exception-Text an den Client weiter.
 */
abstract class PmsTool extends Tool
{
    final public function handle(Request $request): Response|ResponseFactory
    {
        try {
            // Als Closure, damit der Container die protected-Methode aufrufen darf.
            return app()->call($this->execute(...), ['request' => $request]);
        } catch (ValidationException|AuthorizationException $e) {
            // Daraus macht laravel/mcp verständliche Tool-Fehler.
            throw $e;
        } catch (HouseRemovalNeedsConfirmation $e) {
            return Response::error(__('pms.api_error.confirm_house_removal', ['houses' => implode(', ', $e->houseIds)]));
        } catch (HouseUnavailable) {
            return Response::error(__('pms.api_error.house_unavailable'));
        } catch (ModelNotFoundException) {
            return Response::error(__('pms.api_error.not_found'));
        } catch (Throwable $e) {
            report($e);

            return Response::error(__('pms.api_error.server_error'));
        }
    }
}
