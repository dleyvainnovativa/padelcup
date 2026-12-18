<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Http\Request;

/**
 * Manager CRUD for the teams of a team-event tournament (Phase 2). Rosters and
 * the leader pair-builder come in Phase 3; here we manage the squads and their
 * leader contact + magic-link token.
 */
class TournamentTeamController extends Controller
{
    public function index(Tournament $tournament)
    {
        $this->authorize('update', $tournament);

        $tournament->load(['teams' => fn ($q) => $q->orderBy('name')->withCount('pairs')]);

        return view('dashboard.tournaments.teams.index', compact('tournament'));
    }

    public function store(Request $request, Tournament $tournament)
    {
        $this->authorize('update', $tournament);

        $data = $request->validate([
            'name'         => ['required', 'string', 'max:140'],
            'region'       => ['nullable', 'string', 'max:120'],
            'leader_name'  => ['nullable', 'string', 'max:140'],
            'leader_email' => ['nullable', 'email', 'max:190'],
            'leader_phone' => ['nullable', 'string', 'max:40'],
        ]);

        $tournament->teams()->create([
            ...$data,
            'leader_token' => TournamentTeam::newToken(),
            'is_active'    => true,
        ]);

        return redirect()->route('tournament.teams.index', $tournament)->with('status', 'Equipo agregado.');
    }

    public function edit(Tournament $tournament, TournamentTeam $team)
    {
        $this->authorize('update', $tournament);
        abort_unless($team->tournament_id === $tournament->id, 404);

        return view('dashboard.tournaments.teams.edit', compact('tournament', 'team'));
    }

    public function update(Request $request, Tournament $tournament, TournamentTeam $team)
    {
        $this->authorize('update', $tournament);
        abort_unless($team->tournament_id === $tournament->id, 404);

        $data = $request->validate([
            'name'         => ['required', 'string', 'max:140'],
            'region'       => ['nullable', 'string', 'max:120'],
            'leader_name'  => ['nullable', 'string', 'max:140'],
            'leader_email' => ['nullable', 'email', 'max:190'],
            'leader_phone' => ['nullable', 'string', 'max:40'],
            'is_active'    => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        $team->update($data);

        return redirect()->route('tournament.teams.edit', [$tournament, $team])->with('status', 'Equipo actualizado.');
    }

    public function regenerateLink(Tournament $tournament, TournamentTeam $team)
    {
        $this->authorize('update', $tournament);
        abort_unless($team->tournament_id === $tournament->id, 404);

        $team->update(['leader_token' => TournamentTeam::newToken()]);

        return back()->with('status', 'Enlace del líder regenerado. El anterior dejó de funcionar.');
    }

    public function destroy(Tournament $tournament, TournamentTeam $team)
    {
        $this->authorize('update', $tournament);
        abort_unless($team->tournament_id === $tournament->id, 404);

        $team->delete();

        return redirect()->route('tournament.teams.index', $tournament)->with('status', 'Equipo eliminado.');
    }
}
