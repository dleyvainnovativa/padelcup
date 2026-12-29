<?php

namespace App\Http\Controllers\TeamRoundRobin;

use App\Enums\CategoryFormat;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Player;
use App\Models\PlayerAvailability;
use App\Models\TournamentTeam;
use Illuminate\Http\Request;

/**
 * Team-leader portal for a team-event tournament. No account: the magic-link
 * token binds the session to one team.
 *
 * The leader manages, from the imported roster:
 *   - per-player point-tier ELIGIBILITY (which point values each player may play);
 *   - per-player AVAILABILITY across the tournament days.
 *
 * Availability is stored in `player_availabilities` (keyed by normalized name),
 * the same store the SchedulingService honors — so what the leader enters feeds
 * the auto-scheduler directly (off days are skipped; from/until bound the slot).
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

        // Tournament day range.
        $days = [];
        if ($tournament->starts_on && $tournament->ends_on) {
            for ($d = $tournament->starts_on->copy(); $d->lte($tournament->ends_on); $d->addDay()) {
                $days[] = $d->copy();
            }
        }

        // Players union across categories, with their normalized name (the
        // availability key).
        $players = $roster->flatten()->map->player->filter()->unique('id')->sortBy('name')->values();
        $normByPlayer = [];
        foreach ($players as $pl) {
            $normByPlayer[$pl->id] = Player::normalize($pl->name);
        }

        // Existing availability from player_availabilities, keyed [player_id][Y-m-d].
        $avail = [];
        $norms = array_values(array_unique($normByPlayer));
        if (! empty($norms)) {
            $rows = PlayerAvailability::where('tournament_id', $tournament->id)
                ->whereIn('normalized_name', $norms)->get();
            $byNorm = [];
            foreach ($rows as $r) {
                $day = $r->day instanceof \Carbon\Carbon ? $r->day->toDateString() : (string) $r->day;
                $byNorm[$r->normalized_name][$day] = [
                    'off' => (bool) $r->unavailable,
                    'from' => $r->earliest_time ? substr((string) $r->earliest_time, 0, 5) : '',
                    'until' => $r->latest_time ? substr((string) $r->latest_time, 0, 5) : '',
                ];
            }
            foreach ($normByPlayer as $pid => $norm) {
                if (isset($byNorm[$norm])) {
                    $avail[$pid] = $byNorm[$norm];
                }
            }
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
            'elig' => ['nullable', 'array'],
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
            'avail' => ['nullable', 'array'],
        ]);

        // Roster players (id → normalized name) and valid tournament days.
        $rosterPlayers = Player::whereIn('id', $team->rosterEntries()->pluck('player_id')->unique())
            ->get(['id', 'name']);
        $normByPlayer = [];
        foreach ($rosterPlayers as $pl) {
            $normByPlayer[$pl->id] = Player::normalize($pl->name);
        }

        $validDays = [];
        if ($tournament->starts_on && $tournament->ends_on) {
            for ($d = $tournament->starts_on->copy(); $d->lte($tournament->ends_on); $d->addDay()) {
                $validDays[$d->toDateString()] = true;
            }
        }

        foreach ((array) ($data['avail'] ?? []) as $playerId => $byDay) {
            $playerId = (int) $playerId;
            if (! isset($normByPlayer[$playerId]) || ! is_array($byDay)) {
                continue;
            }
            $norm = $normByPlayer[$playerId];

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

                $key = ['tournament_id' => $tournament->id, 'normalized_name' => $norm, 'day' => $day];

                // Empty cell (available all day, no window) → remove any row.
                if (! $off && $from === null && $until === null) {
                    PlayerAvailability::where($key)->delete();
                    continue;
                }

                PlayerAvailability::updateOrCreate($key, [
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
