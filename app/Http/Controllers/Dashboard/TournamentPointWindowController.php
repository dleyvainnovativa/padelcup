<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Models\TournamentPointWindow;
use App\Services\TeamRoundRobin\PointWindowService;
use Illuminate\Http\Request;

/**
 * Manager CRUD for the point windows of a team event (weekday + time range →
 * points). Default is 1 point when no window matches a match's scheduled time.
 */
class TournamentPointWindowController extends Controller
{
    public function __construct(private PointWindowService $windows) {}

    public function index(Tournament $tournament)
    {
        $this->authorize('update', $tournament);

        $pointWindows = $tournament->pointWindows()
            ->orderBy('weekday')->orderBy('starts_at')->get();

        return view('dashboard.teamrr.points', compact('tournament', 'pointWindows'));
    }

    public function store(Request $request, Tournament $tournament)
    {
        $this->authorize('update', $tournament);

        $data = $request->validate([
            'weekday'   => ['required', 'integer', 'between:0,6'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at'   => ['required', 'date_format:H:i', 'after:starts_at'],
            'points'    => ['required', 'integer', 'min:1', 'max:999'],
        ]);

        if ($this->windows->overlaps($tournament, (int) $data['weekday'], $data['starts_at'], $data['ends_at'])) {
            return back()->withErrors(['starts_at' => 'Ese horario se traslapa con otra ventana del mismo día.'])->withInput();
        }

        $tournament->pointWindows()->create($data);

        return redirect()->route('tournament.points.index', $tournament)->with('status', 'Ventana de puntos agregada.');
    }

    public function destroy(Tournament $tournament, TournamentPointWindow $window)
    {
        $this->authorize('update', $tournament);
        abort_unless($window->tournament_id === $tournament->id, 404);

        $window->delete();

        return redirect()->route('tournament.points.index', $tournament)->with('status', 'Ventana eliminada.');
    }
}
