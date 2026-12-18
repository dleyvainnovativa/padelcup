<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Services\TeamRoundRobin\TeamRoundRobinDrawService;

/**
 * Draw screen + fixture generation for a team round-robin category.
 */
class TeamRoundRobinDrawController extends Controller
{
    public function __construct(private TeamRoundRobinDrawService $draw) {}

    public function show(Tournament $tournament, Category $category)
    {
        $this->authorize('update', $tournament);
        abort_unless($category->tournament_id === $tournament->id, 404);
        abort_unless($category->isTeamRoundRobin(), 404);

        $readiness = $this->draw->readiness($category);

        $matches = GameMatch::where('category_id', $category->id)
            ->with(['pairA.player1', 'pairA.player2', 'pairA.team', 'pairB.player1', 'pairB.player2', 'pairB.team'])
            ->orderBy('id')->get();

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
