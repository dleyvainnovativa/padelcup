<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Services\TeamRoundRobin\TeamLeaderboardService;
use Illuminate\Support\Str;

class TeamLeaderboardController extends Controller
{
    public function __construct(private TeamLeaderboardService $board) {}

    public function show(Tournament $tournament)
    {
        $this->authorize('update', $tournament);

        $overall = $this->board->forTournament($tournament);
        $categories = $this->board->categories($tournament)
            ->map(fn ($c) => ['category' => $c, 'rows' => $this->board->forCategory($c)]);

        return view('dashboard.teamrr.leaderboard', compact('tournament', 'overall', 'categories'));
    }

    public function pdf(Tournament $tournament)
    {
        $this->authorize('update', $tournament);

        $overall = $this->board->forTournament($tournament);
        $categories = $this->board->categories($tournament)
            ->map(fn ($c) => ['category' => $c, 'rows' => $this->board->forCategory($c)]);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('stats.teamrr-leaderboard-pdf', [
            'tournament' => $tournament,
            'overall'    => $overall,
            'categories' => $categories,
        ])->setPaper('letter');

        return $pdf->download(Str::slug('posiciones-equipos-' . $tournament->slug) . '.pdf');
    }
}
