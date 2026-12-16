<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\Jornada;
use App\Models\League;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Manager-side jornada management: create rounds, set deadlines, open/close, and
 * review every team's submission (pairs + availability) for a round.
 */
class JornadaController extends Controller
{
    private function authorizeLeague(League $league): void
    {
        $u = Auth::user();
        abort_unless($u && ($u->isManager() || $u->isAdmin()), 403);
        abort_unless($league->managedBy($u), 403);
    }

    /** Jornadas page: round list + add-jornada form (in-context, Phase A nav shell). */
    public function index(League $league)
    {
        $this->authorizeLeague($league);

        $league->load('jornadas');

        return view('dashboard.leagues.jornadas', compact('league'));
    }

    public function store(Request $request, League $league)
    {
        $this->authorizeLeague($league);

        $data = $request->validate([
            'name'                => ['required', 'string', 'max:120'],
            'starts_on'           => ['required', 'date'],
            'ends_on'             => ['required', 'date', 'after_or_equal:starts_on'],
            'submission_deadline' => ['nullable', 'date'],
        ]);

        $jornada = $league->jornadas()->create([
            'name'                => $data['name'],
            'starts_on'           => $data['starts_on'],
            'ends_on'             => $data['ends_on'],
            'submission_deadline' => $data['submission_deadline'] ?? null,
            'status'              => Jornada::ABIERTA,
        ]);

        return redirect()->route('leagues.jornadas.show', [$league, $jornada])
            ->with('status', 'Jornada creada (abierta para preferencias).');
    }

    public function show(League $league, Jornada $jornada)
    {
        $this->authorizeLeague($league);
        abort_unless($jornada->league_id === $league->id, 404);

        $teams = $league->teams()->withCount('players')->get();
        $pairs = $jornada->pairs()->with(['player1:id,name', 'player2:id,name'])->get()->groupBy('team_id');

        // Which teams have submitted any availability this jornada.
        $availTeams = \App\Models\JornadaAvailability::where('jornada_id', $jornada->id)
            ->pluck('normalized_name')->unique();
        $rosterNormByTeam = [];
        foreach ($teams as $t) {
            $rosterNormByTeam[$t->id] = $t->players()->pluck('players.normalized_name')->all();
        }

        return view('dashboard.jornadas.show', compact(
            'league', 'jornada', 'teams', 'pairs', 'availTeams', 'rosterNormByTeam'
        ));
    }

    public function update(Request $request, League $league, Jornada $jornada)
    {
        $this->authorizeLeague($league);
        abort_unless($jornada->league_id === $league->id, 404);

        $data = $request->validate([
            'name'                => ['required', 'string', 'max:120'],
            'starts_on'           => ['required', 'date'],
            'ends_on'             => ['required', 'date', 'after_or_equal:starts_on'],
            'submission_deadline' => ['nullable', 'date'],
            'day_start'           => ['nullable', 'date_format:H:i'],
            'day_end'             => ['nullable', 'date_format:H:i'],
            'slot_minutes'        => ['nullable', 'integer', 'min:15', 'max:240'],
            'courts'              => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        $update = [
            'name'                => $data['name'],
            'starts_on'           => $data['starts_on'],
            'ends_on'             => $data['ends_on'],
            'submission_deadline' => $data['submission_deadline'] ?? null,
        ];
        // Scheduling params: only overwrite when provided (keep defaults otherwise).
        foreach (['day_start', 'day_end', 'slot_minutes', 'courts'] as $k) {
            if (($data[$k] ?? null) !== null) $update[$k] = $data[$k];
        }

        $jornada->update($update);

        return back()->with('status', 'Jornada actualizada.');
    }

    public function updateStatus(Request $request, League $league, Jornada $jornada)
    {
        $this->authorizeLeague($league);
        abort_unless($jornada->league_id === $league->id, 404);

        $data = $request->validate([
            'status' => ['required', Rule::in(Jornada::STATUSES)],
        ]);

        $jornada->update(['status' => $data['status']]);

        return back()->with('status', 'Estado de la jornada actualizado: ' . $jornada->statusLabel() . '.');
    }

    public function destroy(League $league, Jornada $jornada)
    {
        $this->authorizeLeague($league);
        abort_unless($jornada->league_id === $league->id, 404);

        $jornada->delete();

        return redirect()->route('leagues.jornadas.index', $league)->with('status', 'Jornada eliminada.');
    }
}
