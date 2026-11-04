<?php

namespace App\Http\Controllers;

use App\Services\PushService;
use App\Services\ThinkingOfYou;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

class ThinkingController extends Controller
{
    /** Poll: hands over (and clears) a waiting nudge, plus the sender's own cooldown. */
    public function show(Request $request, ThinkingOfYou $thinking): JsonResponse
    {
        $me = $request->user();

        return response()->json([
            'incoming' => $thinking->consume($me),
            'cooldown' => $thinking->cooldownRemaining($me),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, ThinkingOfYou $thinking, PushService $push): JsonResponse
    {
        $me = $request->user();
        $partner = $me->partner();

        if (! $partner) {
            return response()->json(['message' => 'Nincs kinek elküldeni.'], 422);
        }

        if (! $thinking->send($me, $partner)) {
            return response()->json([
                'message' => 'Már jeleztél nemrég, próbáld később.',
                'cooldown' => $thinking->cooldownRemaining($me),
            ], 429);
        }

        // Runs after the response is sent; the shared tag makes a newer nudge replace an older one.
        defer(fn () => $push->sendToUser($partner, [
            'title' => "{$me->name} gondol rád 💗",
            'body' => 'Koppints a megnyitáshoz.',
            'url' => '/dashboard',
            'tag' => 'thinking-of-you',
        ]));
        return response()->json(['cooldown' => $thinking->cooldownRemaining($me)]);
    }
}
