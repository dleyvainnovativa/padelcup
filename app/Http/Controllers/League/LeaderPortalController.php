<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\Jornada;
use App\Models\JornadaAvailability;
use App\Models\LeaguePair;
use App\Models\Player;
use App\Models\Team;
use App\Services\League\JornadaSubmissionService;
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

    public function __construct(
        private RosterService $roster,
        private JornadaSubmissionService $submissions,
    ) {}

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
        $jornadas = Jornada::where('league_id', $team->league_id)->orderByDesc('starts_on')->get();

        return view('public.leagues.leader.home', compact('team', 'jornadas'));
    }

    /** GET equipo/jornada/{jornada} — submit availability + pairs for a round. */
    public function jornada(Request $request, int $jornada)
    {
        $team = $this->currentTeam($request);
        if (! $team) {
            return response()->view('public.leagues.leader.invalid', [], 403);
        }
        $j = $this->resolveJornada($team, $jornada);

        $roster = $team->players()->orderBy('name')->get();
        $pairs = LeaguePair::where('jornada_id', $j->id)->where('team_id', $team->id)
            ->with(['player1:id,name', 'player2:id,name'])->get();

        // Existing availability for this team's roster, keyed [player_id][day].
        $norms = $roster->pluck('normalized_name', 'id');
        $rows = JornadaAvailability::where('jornada_id', $j->id)
            ->whereIn('normalized_name', $norms->values())->get();
        $avail = [];
        foreach ($rows as $r) {
            $pid = $norms->search($r->normalized_name);
            if ($pid === false) continue;
            $avail[$pid][$r->day->toDateString()] = [
                'off'   => (bool) $r->unavailable,
                'from'  => $r->earliest_time ? substr((string) $r->earliest_time, 0, 5) : '',
                'until' => $r->latest_time ? substr((string) $r->latest_time, 0, 5) : '',
            ];
        }

        return view('public.leagues.leader.jornada', [
            'team' => $team, 'jornada' => $j, 'roster' => $roster, 'pairs' => $pairs, 'avail' => $avail,
        ]);
    }

    public function saveAvailability(Request $request, int $jornada)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);
        $j = $this->resolveJornada($team, $jornada);
        abort_unless($j->isOpen(), 403, 'La jornada está cerrada.');

        $this->submissions->saveAvailability($j, $team, (array) $request->input('avail', []));

        return back()->with('status', 'Preferencias de fecha guardadas.');
    }

    public function addPair(Request $request, int $jornada)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);
        $j = $this->resolveJornada($team, $jornada);
        abort_unless($j->isOpen(), 403, 'La jornada está cerrada.');

        $data = $request->validate([
            'player1_id'     => ['required', 'integer'],
            'player2_id'     => ['nullable', 'integer'],
            'category_label' => ['nullable', 'string', 'max:80'],
        ]);

        [$pair, $error] = $this->submissions->addPair(
            $j, $team, (int) $data['player1_id'], $data['player2_id'] ? (int) $data['player2_id'] : null, $data['category_label'] ?? null
        );

        return $error ? back()->withErrors(['pair' => $error]) : back()->with('status', 'Pareja agregada.');
    }

    public function removePair(Request $request, LeaguePair $pair)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);
        abort_unless($pair->team_id === $team->id, 404);
        abort_unless($pair->jornada && $pair->jornada->isOpen(), 403, 'La jornada está cerrada.');

        $this->submissions->removePair($pair);

        return back()->with('status', 'Pareja eliminada.');
    }

    private function resolveJornada(Team $team, int $jornadaId): Jornada
    {
        return Jornada::where('league_id', $team->league_id)->findOrFail($jornadaId);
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
