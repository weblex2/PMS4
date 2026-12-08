<?php

namespace App\Http\Controllers;

use App\Actions\Houses\SwitchHouse;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchHouseController extends Controller
{
    public function __invoke(Request $request, SwitchHouse $action): RedirectResponse
    {
        abort_unless($request->user()->is_active, 403);

        $request->validate(['house_id' => ['required', 'integer']]);

        try {
            $house = $action->handle($request->user(), (int) $request->input('house_id'));

            Notification::make()
                ->title(__('pms.switcher.notifications.switched.title'))
                ->body(__('pms.switcher.notifications.switched.body', ['name' => $house->name]))
                ->success()
                ->send();
        } catch (AuthorizationException) {
            Notification::make()
                ->title(__('pms.switcher.notifications.denied.title'))
                ->body(__('pms.switcher.notifications.denied.body'))
                ->danger()
                ->persistent()
                ->send();
        }

        $overview = $this->houseResourceOverview(url()->previous('/admin'));

        return $overview ? redirect($overview) : redirect()->back(fallback: '/admin');
    }

    /** Datensatz- und Anlege-URLs einer Haus-Resource gehören zum alten Haus: dann zur Übersicht. */
    private function houseResourceOverview(string $previous): ?string
    {
        $path = (string) parse_url($previous, PHP_URL_PATH);

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            if (! str_starts_with($resource::getModel(), 'App\\Models\\House\\')) {
                continue;
            }

            $index = $resource::getUrl('index', panel: 'admin');

            if (str_starts_with($path, parse_url($index, PHP_URL_PATH).'/')) {
                return $index;
            }
        }

        return null;
    }
}
