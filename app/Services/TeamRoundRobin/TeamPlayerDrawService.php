<?php

namespace App\Services\TeamRoundRobin;

use App\Enums\MatchState;
use App\Models\Category;
use App\Models\GameMatch;
use App\Models\Pair;
use App\Models\TournamentTeam;
use Illuminate\Support\Facades\DB;

/**
 * Generates a team *player* category's fixtures with the player-based planner.
 *
 * Reads the per-category ROSTER (tournament_team_players) + each player's tier
 * ELIGIBILITY, builds the planner spec (T participating teams, J players each,
 * the points schedule, per-player eligible tiers), plans + verifies, then:
 *   - forms the pairs the generator chose (distinct partnerships → Pair rows,
 *     tournament_team_id set), reused across the matches that use them;
 *   - creates GameMatch rows (group_id = null, round = null → phaseKey()='groups',
 *     so auto-schedule / mesa / scoring treat them like round-robin matches),
 *     each stamped with its point_tier_id.
 *
 * Supersedes the fixed-pair TeamRoundRobinDrawService (which read leader-built
 * pairs). The hard verifier gate in the planner means an invalid draw is never
 * persisted.
 */
class TeamPlayerDrawService
{
    public function __construct(private TeamPlayerPlanner $planner) {}

    /**
     * Readiness report for the draw screen.
     *
     * @return array{
     *   J: ?int, tiers: array, T: int, total: ?int,
     *   teams: array<int, array{id:int,name:string,players:int,ok:bool}>,
     *   ready: bool, reason: ?string, has_results: bool, existing_matches: int
     * }
     */
    public function readiness(Category $category): array
    {
        $category->loadMissing('pointTiers');
        $J = $category->trr_players_per_team ? (int) $category->trr_players_per_team : null;
        $tiers = $category->pointTiers->map(fn ($t) => ['points' => (int) $t->points, 'count' => (int) $t->matches_per_player])->values()->all();

        $tournament = $category->tournament;
        $activeTeams = $tournament->teams()->where('is_active', true)->orderBy('name')->get();

        // Roster counts per team in this category.
        $counts = \App\Models\TeamRosterEntry::where('category_id', $category->id)
            ->selectRaw('tournament_team_id, COUNT(*) as c')
            ->groupBy('tournament_team_id')
            ->pluck('c', 'tournament_team_id');

        $teams = [];
        $participating = 0;
        foreach ($activeTeams as $t) {
            $c = (int) ($counts[$t->id] ?? 0);
            if ($c > 0) $participating++;
            $teams[] = ['id' => $t->id, 'name' => $t->name, 'players' => $c, 'ok' => $J !== null && $c === $J];
        }

        $T = $participating;
        $existing = GameMatch::where('category_id', $category->id)->count();
        $hasResults = GameMatch::where('category_id', $category->id)
            ->where(fn ($q) => $q->whereNotNull('winner_pair_id')->orWhere('state', MatchState::Confirmed->value))
            ->exists();

        $reason = null;
        $ready = false;
        $total = null;

        if ($J === null || count($tiers) === 0) {
            $reason = 'Configura los jugadores por equipo (J) y el esquema de puntos en la categoría.';
        } elseif ($T < 2) {
            $reason = 'Se necesitan al menos 2 equipos con jugadores en el roster de esta categoría.';
        } else {
            $bad = array_filter($teams, fn ($x) => $x['players'] > 0 && $x['players'] !== $J);
            if ($bad) {
                $names = implode(', ', array_map(fn ($x) => "{$x['name']} ({$x['players']})", $bad));
                $reason = "Cada equipo debe tener exactamente {$J} jugadores en el roster. Revisa: {$names}.";
            } else {
                [$spec] = $this->buildSpec($category, $J, $tiers);
                $v = $this->planner->validate($spec);
                if (! $v['valid']) {
                    $reason = $v['reason'];
                } else {
                    $ready = true;
                    $total = $this->planner->totalMatches($spec);
                }
            }
        }

        return [
            'J' => $J, 'tiers' => $tiers, 'T' => $T, 'total' => $total,
            'teams' => $teams, 'ready' => $ready, 'reason' => $reason,
            'has_results' => $hasResults, 'existing_matches' => $existing,
        ];
    }

    /**
     * (Re)generate fixtures. @return array{ok:bool, error:?string, created:int}
     */
    public function generate(Category $category): array
    {
        $category->loadMissing('pointTiers');
        $r = $this->readiness($category);

        if (! $r['ready']) {
            return ['ok' => false, 'error' => $r['reason'] ?? 'La categoría no está lista para generar.', 'created' => 0];
        }
        if ($r['has_results']) {
            return ['ok' => false, 'error' => 'Ya hay resultados capturados; borra los resultados antes de regenerar el rol.', 'created' => 0];
        }

        $J = (int) $category->trr_players_per_team;
        $tiers = $category->pointTiers->map(fn ($t) => ['points' => (int) $t->points, 'count' => (int) $t->matches_per_player])->values()->all();

        [$spec, $teamSlots, $teamIds, $tierIds] = $this->buildSpec($category, $J, $tiers);

        $plan = $this->planner->plan($spec, seed: $category->id + 1);
        if ($plan['matches'] === null) {
            return ['ok' => false, 'error' => $plan['error'] ?? $plan['reason'] ?? 'No se pudo generar el rol.', 'created' => 0];
        }

        $created = 0;
        DB::transaction(function () use ($category, $plan, $teamSlots, $teamIds, $tierIds, &$created) {
            // Clear existing fixtures and the pairs this generator previously made
            // (team pairs only; normal pairs have a null tournament_team_id).
            GameMatch::where('category_id', $category->id)->delete();
            Pair::where('category_id', $category->id)->whereNotNull('tournament_team_id')->delete();

            $pairCache = []; // "teamIdx:lo-hi" => pair_id

            $pairFor = function (int $teamIdx, array $slots) use (&$pairCache, $teamSlots, $teamIds, $category): int {
                sort($slots);
                [$lo, $hi] = $slots;
                $key = "$teamIdx:$lo-$hi";
                if (! isset($pairCache[$key])) {
                    $pair = Pair::create([
                        'category_id' => $category->id,
                        'tournament_team_id' => $teamIds[$teamIdx],
                        'is_singles' => false,
                        'player1_id' => $teamSlots[$teamIdx][$lo],
                        'player2_id' => $teamSlots[$teamIdx][$hi],
                    ]);
                    $pairCache[$key] = $pair->id;
                }
                return $pairCache[$key];
            };

            foreach ($plan['matches'] as $m) {
                $pa = $pairFor($m['teamA'], $m['pairA']);
                $pb = $pairFor($m['teamB'], $m['pairB']);
                GameMatch::create([
                    'category_id' => $category->id,
                    'group_id' => null,
                    'round' => null,
                    'pair_a_id' => $pa,
                    'pair_b_id' => $pb,
                    'point_tier_id' => $tierIds[$m['tier']] ?? null,
                    'state' => MatchState::Scheduled->value,
                ]);
                $created++;
            }
        });

        return ['ok' => true, 'error' => null, 'created' => $created];
    }

    /**
     * Build the planner spec from the roster + eligibility.
     *
     * @return array{0: array, 1: array<int,array<int,int>>, 2: array<int,int>, 3: array<int,int>}
     *   [spec, teamSlots(teamIdx→slot→player_id), teamIds(teamIdx→team_id), tierIds(tierIdx→tier_id)]
     */
    private function buildSpec(Category $category, int $J, array $tiers): array
    {
        $tournament = $category->tournament;
        $activeTeams = $tournament->teams()->where('is_active', true)->orderBy('name')->get();

        // Ordered tier ids (same order as $tiers), and tier_id → tierIndex.
        $tierModels = $category->pointTiers; // already ordered by sort_order, points
        $tierIds = $tierModels->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
        $tierIndexById = [];
        foreach ($tierIds as $idx => $id) {
            $tierIndexById[$id] = $idx;
        }

        $teamSlots = [];   // teamIdx → [slot => player_id]
        $teamIds = [];     // teamIdx → team_id
        $eligibility = []; // teamIdx → [slot => [tierIdx,...]]  (only restricted players)
        $teamIdx = 0;

        foreach ($activeTeams as $team) {
            $entries = \App\Models\TeamRosterEntry::where('tournament_team_id', $team->id)
                ->where('category_id', $category->id)
                ->with(['player:id,name', 'pointTiers:id'])
                ->get();
            if ($entries->isEmpty()) {
                continue; // not participating
            }

            // Stable slot order: player name, then id.
            $entries = $entries->sortBy([
                fn ($e) => $e->player?->name ?? '',
                fn ($e) => $e->player_id,
            ])->values();

            $slots = [];
            foreach ($entries as $slot => $entry) {
                $slots[$slot] = (int) $entry->player_id;

                // Explicit eligibility only (empty pivot = all tiers → omit).
                $explicit = $entry->pointTiers->pluck('id')->map(fn ($i) => (int) $i)->all();
                if (count($explicit) > 0) {
                    $idxs = [];
                    foreach ($explicit as $tid) {
                        if (isset($tierIndexById[$tid])) {
                            $idxs[] = $tierIndexById[$tid];
                        }
                    }
                    sort($idxs);
                    $eligibility[$teamIdx][$slot] = $idxs;
                }
            }

            $teamSlots[$teamIdx] = $slots;
            $teamIds[$teamIdx] = (int) $team->id;
            $teamIdx++;
        }

        $spec = [
            'T' => count($teamSlots),
            'J' => $J,
            'tiers' => $tiers,
            'eligibility' => $eligibility,
        ];

        return [$spec, $teamSlots, $teamIds, $tierIds];
    }
}
