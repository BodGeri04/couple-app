<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\LoveLetter;
use App\Models\ShoppingItem;
use App\Models\Wish;
use App\Services\MonthlyCheckins;
use App\Services\Settings;
use App\Services\ThinkingOfYou;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, ThinkingOfYou $thinking, MonthlyCheckins $checkins): Response
    {
        $me = $request->user()->id;
        $cycle = Settings::bool('feature_checkins') ? $checkins->current() : null;

        return Inertia::render('Dashboard', [
            'checkin' => $cycle ? [
                'id' => $cycle->id,
                'label' => $cycle->label(),
                'state' => $checkins->stateFor($cycle, $request->user()),
                'recap_seen' => $checkins->recapSeen($cycle, $request->user()),
            ] : null,
            // Consumed here, so opening the app counts as "viewed". The page keeps it in local state.
            'thinkingIncoming' => $thinking->consume($request->user()),
            'thinkingCooldown' => $thinking->cooldownRemaining($request->user()),
            'nextEvent' => CalendarEvent::upcoming(1)->first()?->toPayload(),
            'shoppingOpen' => ShoppingItem::where('is_checked', false)->count(),
            'wishesPending' => Wish::where('user_id', '!=', $me)->whereNull('reaction')->count(),
            'lettersCount' => LoveLetter::due()->where('recipient_id', $me)->count(),
        ]);
    }
}