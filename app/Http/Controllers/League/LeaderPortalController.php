<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\Team;
use App\Services\League\RosterService;
use Illuminate\Http\Request;

/**
 * Team-leader portal on the league subdomain. No account: the magic-link token
 * binds the session to one team. Everything here is scoped to that team.
 * Jornadas, availability and pairs arrive in Phase 2.
 */
class LeaderPortalController extends Controller
{
    private const SESSION_KEY = 'league_leader_team_id';

    public function __construct(private RosterService $roster) {}

    /** GET equipo/{token} — bind the session to the team, then go to the portal. */
    public function enter(string $token, Request $request)
    {
        $team = Team::where('leader_token', $token)->where('is_active', true)->first();

        if (! $team || ! $team->league || ! $team->league->is_active) {
            return response()->view('public.leagues.leader.invalid', [], 404);
        }

        $request->session()->put(self::SESSION_KEY, $team->id);

        return redirect()->route('league.leader.home');
    }

    /** GET equipo — portal home (team + roster). */
    public function home(Request $request)
    {
        $team = $this->currentTeam($request);
        if (! $team) {
            return response()->view('public.leagues.leader.invalid', [], 403);
        }

        $team->load('players');

        return view('public.leagues.leader.home', compact('team'));
    }

    public function addPlayer(Request $request)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);

        $request->validate([
            'name'  => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $this->roster->addPlayer($team, $request->only('name', 'email', 'phone'));

        return back()->with('status', 'Jugador agregado.');
    }

    public function removePlayer(Request $request, Player $player)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);

        $this->roster->removePlayer($team, $player);

        return back()->with('status', 'Jugador quitado.');
    }

    public function exit(Request $request)
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('league.public.index');
    }

    /** The team bound to this session, if still valid. */
    private function currentTeam(Request $request): ?Team
    {
        $id = $request->session()->get(self::SESSION_KEY);
        if (! $id) return null;

        $team = Team::with('league')->find($id);
        if (! $team || ! $team->is_active || ! $team->league || ! $team->league->is_active) {
            return null;
        }
        return $team;
    }
}
