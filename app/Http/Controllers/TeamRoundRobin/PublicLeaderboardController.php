<?php

namespace App\Http\Controllers\TeamRoundRobin;

use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Services\TeamRoundRobin\TeamLeaderboardService;

class PublicLeaderboardController extends Controller
{
    public function __construct(private TeamLeaderboardService $board) {}

    public function show(Tournament $tournament)
    {
        abort_unless($tournament->team_mode, 404);

        $overall = $this->board->forTournament($tournament);
        $categories = $this->board->categories($tournament)
            ->map(fn ($c) => ['category' => $c, 'rows' => $this->board->forCategory($c)]);
        $ads = \App\Models\Ad::forTournament($tournament);

        return view('tournament-leader.public-leaderboard', compact('tournament', 'overall', 'categories', 'ads'));
    }
}
