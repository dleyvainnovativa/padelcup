<?php

namespace App\Http\Controllers\TeamRoundRobin;

use App\Enums\CategoryFormat;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\TournamentPlayerAvailability;
use App\Models\TournamentTeam;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Team-leader portal for a team-event tournament. No account: the magic-link
 * token binds the session to one team.
 *
 * As of the player-format redesign (2026-12-22) the leader NO LONGER builds
 * pairs — the fixture generator forms them with partner rotation (Phase 4).
 * The leader instead manages, from the imported roster:
 *   - per-player point-tier ELIGIBILITY (which point values each player may play);
 *   - per-player AVAILABILITY across the tournament days.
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

    /** GET equipo-torneo — portal home: availability + per-category eligibility. */
    public function home(Request $request)
    {
        $team = $this->currentTeam($request);
        if (! $team) {
            return response()->view('tournament-leader.invalid', [], 403);
        }
        $tournament = $team->tournament;

        $categories = $tournament->categories()
            ->where('format', CategoryFormat::TeamRoundRobin->value)
            ->with('pointTiers')
            ->orderBy('name')->get();

        // Roster entries for this team, eager eligibility, grouped by category.
        $roster = $team->rosterEntries()
            ->with(['player:id,name', 'pointTiers:id'])
            ->get()
            ->groupBy('category_id');

        // Current eligibility: [category_id][player_id] => [tier_id, ...] (empty = all).
        $eligibility = [];
        foreach ($roster as $catId => $entries) {
            foreach ($entries as $entry) {
                $eligibility[$catId][$entry->player_id] = $entry->pointTiers->pluck('id')->map(fn ($i) => (int) $i)->all();
            }
        }

        // Tournament day range (for the availability grid).
        $days = [];
        if ($tournament->starts_on && $tournament->ends_on) {
            for ($d = $tournament->starts_on->copy(); $d->lte($tournament->ends_on); $d->addDay()) {
                $days[] = $d->copy();
            }
        }

        // Players union across all this team's categories (availability is per
        // person, not per category).
        $players = $roster->flatten()->map->player->filter()->unique('id')->sortBy('name')->values();

        // Existing availability for those players, keyed [player_id][Y-m-d].
        $avail = [];
        $rows = TournamentPlayerAvailability::where('tournament_id', $tournament->id)
            ->whereIn('player_id', $players->pluck('id'))->get();
        foreach ($rows as $r) {
            $avail[$r->player_id][$r->day->toDateString()] = [
                'off' => (bool) $r->unavailable,
                'from' => $r->earliest_time ? substr((string) $r->earliest_time, 0, 5) : '',
                'until' => $r->latest_time ? substr((string) $r->latest_time, 0, 5) : '',
            ];
        }

        return view('tournament-leader.home', compact(
            'team', 'tournament', 'categories', 'roster', 'eligibility', 'days', 'players', 'avail'
        ));
    }

    /** POST equipo-torneo/elegibilidad — save one category's per-player tiers. */
    public function saveEligibility(Request $request)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);

        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'elig' => ['nullable', 'array'],            // elig[player_id][] = tier_id
        ]);

        $category = Category::where('tournament_id', $team->tournament_id)
            ->with('pointTiers:id,category_id')
            ->find((int) $data['category_id']);
        if (! $category || ! $category->isTeamRoundRobin()) {
            return back()->withErrors(['elig' => 'Categoría inválida.']);
        }

        $validTierIds = $category->pointTiers->pluck('id')->map(fn ($i) => (int) $i)->all();
        $elig = (array) ($data['elig'] ?? []);

        $entries = $team->rosterEntries()->where('category_id', $category->id)->get();
        foreach ($entries as $entry) {
            $picked = array_values(array_intersect(
                array_map('intval', (array) ($elig[$entry->player_id] ?? [])),
                $validTierIds,
            ));
            // sync([]) stores no rows → resolves to "all tiers" (safe default).
            $entry->pointTiers()->sync($picked);
        }

        return back()
            ->with('status', 'Elegibilidad guardada para ' . $category->name . '.')
            ->withFragment('cat-' . $category->id);
    }

    /** POST equipo-torneo/disponibilidad — save the team's availability grid. */
    public function saveAvailability(Request $request)
    {
        $team = $this->currentTeam($request);
        abort_unless($team, 403);
        $tournament = $team->tournament;

        $data = $request->validate([
            'avail' => ['nullable', 'array'],           // avail[player_id][Y-m-d] = {off,from,until}
        ]);

        // Only players actually on this team's roster, and only days in range.
        $rosterPlayerIds = $team->rosterEntries()->pluck('player_id')->map(fn ($i) => (int) $i)->unique()->all();
        $validDays = [];
        if ($tournament->starts_on && $tournament->ends_on) {
            for ($d = $tournament->starts_on->copy(); $d->lte($tournament->ends_on); $d->addDay()) {
                $validDays[$d->toDateString()] = true;
            }
        }

        foreach ((array) ($data['avail'] ?? []) as $playerId => $byDay) {
            $playerId = (int) $playerId;
            if (! in_array($playerId, $rosterPlayerIds, true) || ! is_array($byDay)) {
                continue;
            }
            foreach ($byDay as $day => $cell) {
                if (! isset($validDays[$day]) || ! is_array($cell)) {
                    continue;
                }
                $off = (bool) ($cell['off'] ?? false);
                $from = $this->timeOrNull($cell['from'] ?? null);
                $until = $this->timeOrNull($cell['until'] ?? null);
                if ($off) {
                    $from = $until = null;
                }

                $key = ['tournament_id' => $tournament->id, 'player_id' => $playerId, 'day' => $day];

                // An empty cell (available all day, no window) → remove any row.
                if (! $off && $from === null && $until === null) {
                    TournamentPlayerAvailability::where($key)->delete();
                    continue;
                }

                TournamentPlayerAvailability::updateOrCreate($key, [
                    'tournament_team_id' => $team->id,
                    'unavailable' => $off,
                    'earliest_time' => $from,
                    'latest_time' => $until,
                ]);
            }
        }

        return back()
            ->with('status', 'Disponibilidad guardada.')
            ->withFragment('disponibilidad');
    }

    public function exit(Request $request)
    {
        $request->session()->forget(self::SESSION_KEY);
        return response()->view('tournament-leader.invalid', ['exited' => true]);
    }

    private function timeOrNull(?string $t): ?string
    {
        $t = trim((string) $t);
        if ($t === '') {
            return null;
        }
        // Accept "HH:MM" → "HH:MM:00".
        return strlen($t) === 5 ? $t . ':00' : $t;
    }

    private function currentTeam(Request $request): ?TournamentTeam
    {
        $id = $request->session()->get(self::SESSION_KEY);
        if (! $id) {
            return null;
        }

        $team = TournamentTeam::with('tournament')->find($id);
        if (! $team || ! $team->is_active || ! $team->tournament || ! $team->tournament->team_mode) {
            return null;
        }
        return $team;
    }
}
