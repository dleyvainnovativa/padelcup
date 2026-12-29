<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Services\TeamRoundRobin\TeamPlayerDrawService;

/**
 * Draw screen + fixture generation for a team *player* category. Uses the
 * player-based draw service (roster + eligibility → planner → pairs + matches).
 */
class TeamRoundRobinDrawController extends Controller
{
    public function __construct(private TeamPlayerDrawService $draw) {}

    public function show(Tournament $tournament, Category $category)
    {
        $this->authorize('update', $tournament);
        abort_unless($category->tournament_id === $tournament->id, 404);
        abort_unless($category->isTeamRoundRobin(), 404);

        $readiness = $this->draw->readiness($category);

        $matches = GameMatch::where('category_id', $category->id)
            ->with([
                'pairA.player1', 'pairA.player2', 'pairA.team',
                'pairB.player1', 'pairB.player2', 'pairB.team',
                'pointTier',
            ])
            ->orderBy('point_tier_id')->orderBy('id')->get();

        return view('dashboard.teamrr.draw', compact('tournament', 'category', 'readiness', 'matches'));
    }

    public function generate(Tournament $tournament, Category $category)
    {
        $this->authorize('update', $tournament);
        abort_unless($category->tournament_id === $tournament->id, 404);
        abort_unless($category->isTeamRoundRobin(), 404);

        $res = $this->draw->generate($category);

        if (! $res['ok']) {
            return redirect()->route('draw.teamrr', [$tournament, $category])->withErrors(['draw' => $res['error']]);
        }

        return redirect()->route('draw.teamrr', [$tournament, $category])
            ->with('status', "Rol generado: {$res['created']} partidos. Ya puedes programar y capturar resultados.");
    }
}
