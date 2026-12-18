<?php

namespace App\Http\Controllers\TeamRoundRobin;

use App\Enums\CategoryFormat;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Pair;
use App\Models\TournamentTeam;
use Illuminate\Http\Request;

/**
 * Team-leader portal for a team-event tournament. No account: the magic-link
 * token binds the session to one team. The leader builds the team's pairs per
 * category from the imported roster, up to P (trr_pairs_per_team), fixed lineups.
 */
class LeaderPortalController extends Controller
{
    private const SESSION_KEY = 'trr_leader_team_id';

    /** GET equipo-torneo/{token} — bind the session, go to the portal. */
    public function enter(string $token, Request $request)
    {
        $team = TournamentTeam::with('tournament')
            ->where('leader_token', $token)->where('is_active', true)->first();

        if (! $team || ! $team->tournament || ! $team->tournament->team_mode) {
            return response()->view('tournament-leader.invalid', [], 404);
        }

        $request->session()->put(self::SESSION_KEY, $team->id);

        return redirect()->route('tournament.team.home');
    }

    /** GET equipo-torneo — portal home: per-category rosters + pair builders. */
    public function home(Request $request)
    {
        $team = $this->currentTeam($request);
        if (! $team) {
            return response()->view('tournament-leader.invalid', [], 403);
        }

        // Team-RR categories in this tournament.
        $categories = $team->tournament->categories()
            ->where('format', CategoryFormat::TeamRoundRobin->value)
            ->orderBy('name')->get();

        // Roster entries for this team, grouped by category_id → [Player].
        $roster = $team->rosterEntries()->with('player:id,name')->get()
            ->groupBy('category_id');

        // Existing pairs for this team, grouped by category_id.
        $pairs = Pair::where('tournament_team_id', $team->id)
            ->with(['player1:id,name', 'player2:id,name'])
            ->get()->groupBy('category_id');

        return view('tournament-leader.home', compact('team', 'categories', 'roster', 'pairs'));
    }

    public function addPair(Request $request)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);

        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'player1_id'  => ['required', 'integer'],
            'player2_id'  => ['required', 'integer', 'different:player1_id'],
        ]);

        $error = $this->validateAndCreatePair($team, (int) $data['category_id'], (int) $data['player1_id'], (int) $data['player2_id']);

        return $error ? back()->withErrors(['pair' => $error]) : back()->with('status', 'Pareja agregada.');
    }

    public function removePair(Request $request, Pair $pair)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);
        abort_unless($pair->tournament_team_id === $team->id, 404);

        $pair->delete();

        return back()->with('status', 'Pareja eliminada.');
    }

    public function exit(Request $request)
    {
        $request->session()->forget(self::SESSION_KEY);
        return response()->view('tournament-leader.invalid', ['exited' => true]);
    }

    /** Returns an error string, or null on success (pair created). */
    private function validateAndCreatePair(TournamentTeam $team, int $categoryId, int $p1, int $p2): ?string
    {
        $category = Category::where('tournament_id', $team->tournament_id)->find($categoryId);
        if (! $category || ! $category->isTeamRoundRobin()) {
            return 'Categoría inválida.';
        }

        $P = (int) ($category->trr_pairs_per_team ?? 0);
        if ($P < 1) {
            return 'Esta categoría no tiene configuradas las parejas por equipo.';
        }

        // Both players must be on this team's roster for this category.
        $rosterIds = $team->rosterEntries()->where('category_id', $categoryId)->pluck('player_id')->all();
        if (! in_array($p1, $rosterIds, true) || ! in_array($p2, $rosterIds, true)) {
            return 'Ambos jugadores deben estar en el roster de esta categoría.';
        }

        // Cap: at most P pairs for this team in this category.
        $existing = Pair::where('tournament_team_id', $team->id)->where('category_id', $categoryId)->get();
        if ($existing->count() >= $P) {
            return "Ya tienes {$P} parejas en esta categoría (el máximo).";
        }

        // Fixed lineups: a player can be in only one pair per category.
        foreach ($existing as $pr) {
            foreach ([$pr->player1_id, $pr->player2_id] as $pid) {
                if ($pid === $p1 || $pid === $p2) {
                    return 'Uno de los jugadores ya está en otra pareja de esta categoría.';
                }
            }
        }

        Pair::create([
            'category_id'        => $categoryId,
            'tournament_team_id' => $team->id,
            'is_singles'         => false,
            'player1_id'         => $p1,
            'player2_id'         => $p2,
        ]);

        return null;
    }

    private function currentTeam(Request $request): ?TournamentTeam
    {
        $id = $request->session()->get(self::SESSION_KEY);
        if (! $id) return null;

        $team = TournamentTeam::with('tournament')->find($id);
        if (! $team || ! $team->is_active || ! $team->tournament || ! $team->tournament->team_mode) {
            return null;
        }
        return $team;
    }
}
