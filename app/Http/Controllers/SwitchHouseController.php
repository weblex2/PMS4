<?php

namespace App\Http\Controllers;

use App\Actions\Houses\SwitchHouse;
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

        return redirect()->back(fallback: '/admin');
    }
}
