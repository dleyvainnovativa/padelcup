<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Tournament;

/**
 * "Pantalla" builder: a manager screen to pick venues + parameters and generate
 * the public kiosk URL (/t/{tournament}/pantalla?…) to bookmark on a TV. The
 * display itself is URL-param driven, so there is nothing to persist here.
 */
class DisplayConfigController extends Controller
{
    public function edit(Tournament $tournament)
    {
        $this->authorize('view', $tournament);

        $venues = $tournament->venues()->orderBy('name')->get(['id', 'name']);

        // Play days for the optional "pin a date" selector.
        $days = $tournament->playDays()->map(fn($d) => [
            'value' => $d->format('Y-m-d'),
            'label' => ucfirst($d->locale('es')->translatedFormat('l d M')),
        ])->values();

        // Team round-robin categories, for the leaderboard pantalla mode.
        $trrCategories = $tournament->team_mode
            ? $tournament->categories()
                ->where('format', \App\Enums\CategoryFormat::TeamRoundRobin->value)
                ->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('dashboard.display.config', [
            'tournament'    => $tournament,
            'venues'        => $venues,
            'days'          => $days,
            'trrCategories' => $trrCategories,
            'displayBase'   => route('public.display', $tournament),
        ]);
    }
}
