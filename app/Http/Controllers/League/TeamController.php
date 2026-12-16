<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\League;
use App\Models\Player;
use App\Models\Team;
use App\Services\League\RosterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Manager-side team management, nested under a league. Teams are created and
 * their roster + leader link managed here; the leader themselves uses the magic
 * link into the subdomain portal (LeaderPortalController).
 */
class TeamController extends Controller
{
    public function __construct(private RosterService $roster) {}

    private function authorizeLeague(League $league): void
    {
        $u = Auth::user();
        abort_unless($u && ($u->isManager() || $u->isAdmin()), 403);
        abort_unless($league->managedBy($u), 403);
    }

    /** Equipos page: team list + add-team form (in-context, Phase A nav shell). */
    public function index(League $league)
    {
        $this->authorizeLeague($league);

        $league->load(['teams' => fn ($q) => $q->withCount('players')]);

        return view('dashboard.leagues.teams', compact('league'));
    }

    public function store(Request $request, League $league)
    {
        $this->authorizeLeague($league);

        $data = $request->validate([
            'name'         => ['required', 'string', 'max:140'],
            'region'       => ['nullable', 'string', 'max:120'],
            'leader_name'  => ['nullable', 'string', 'max:120'],
            'leader_email' => ['nullable', 'email', 'max:160'],
            'leader_phone' => ['nullable', 'string', 'max:40'],
        ]);

        $team = $league->teams()->create([
            'name'         => $data['name'],
            'region'       => $data['region'] ?? null,
            'leader_name'  => $data['leader_name'] ?? null,
            'leader_email' => $data['leader_email'] ?? null,
            'leader_phone' => $data['leader_phone'] ?? null,
            'leader_token' => Team::newToken(),
            'is_active'    => true,
        ]);

        return redirect()->route('leagues.teams.edit', [$league, $team])
            ->with('status', 'Equipo creado. Comparte el enlace del líder y arma el roster.');
    }

    public function edit(League $league, Team $team)
    {
        $this->authorizeLeague($league);
        abort_unless($team->league_id === $league->id, 404);

        $team->load('players');

        return view('dashboard.teams.edit', compact('league', 'team'));
    }

    public function update(Request $request, League $league, Team $team)
    {
        $this->authorizeLeague($league);
        abort_unless($team->league_id === $league->id, 404);

        $data = $request->validate([
            'name'         => ['required', 'string', 'max:140'],
            'region'       => ['nullable', 'string', 'max:120'],
            'leader_name'  => ['nullable', 'string', 'max:120'],
            'leader_email' => ['nullable', 'email', 'max:160'],
            'leader_phone' => ['nullable', 'string', 'max:40'],
            'is_active'    => ['nullable', 'boolean'],
        ]);

        $team->update([
            'name'         => $data['name'],
            'region'       => $data['region'] ?? null,
            'leader_name'  => $data['leader_name'] ?? null,
            'leader_email' => $data['leader_email'] ?? null,
            'leader_phone' => $data['leader_phone'] ?? null,
            'is_active'    => $request->boolean('is_active', true),
        ]);

        return redirect()->route('leagues.teams.edit', [$league, $team])
            ->with('status', 'Equipo actualizado.');
    }

    public function destroy(League $league, Team $team)
    {
        $this->authorizeLeague($league);
        abort_unless($team->league_id === $league->id, 404);

        $team->delete();

        return redirect()->route('leagues.teams.index', $league)->with('status', 'Equipo eliminado.');
    }

    /** Rotate the leader token — the old magic link stops working immediately. */
    public function regenerateLink(League $league, Team $team)
    {
        $this->authorizeLeague($league);
        abort_unless($team->league_id === $league->id, 404);

        $team->update(['leader_token' => Team::newToken()]);

        return back()->with('status', 'Enlace del líder regenerado. El anterior ya no funciona.');
    }

    public function addPlayer(Request $request, League $league, Team $team)
    {
        $this->authorizeLeague($league);
        abort_unless($team->league_id === $league->id, 404);

        $request->validate([
            'name'  => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $this->roster->addPlayer($team, $request->only('name', 'email', 'phone'));

        return back()->with('status', 'Jugador agregado al roster.');
    }

    public function removePlayer(League $league, Team $team, Player $player)
    {
        $this->authorizeLeague($league);
        abort_unless($team->league_id === $league->id, 404);

        $this->roster->removePlayer($team, $player);

        return back()->with('status', 'Jugador quitado del roster.');
    }
}
