<?php

namespace App\Services\TeamRoundRobin;

use App\Enums\MatchState;
use App\Models\Category;
use App\Models\GameMatch;
use App\Models\Pair;
use Illuminate\Support\Facades\DB;

/**
 * Turns a team round-robin category's team pairs into real GameMatch rows, using
 * the planner. Team-RR matches carry group_id = null and round = null, so the
 * existing scheduler treats them as the 'groups' phase and the mesa/scoring pick
 * them up like any round-robin match.
 */
class TeamRoundRobinDrawService
{
    public function __construct(private TeamRoundRobinPlanner $planner) {}

    /**
     * Readiness report for the draw screen: per-team pair counts and whether the
     * roster matches the configured P across T ≥ 2 teams, plus the planner check
     * for (T, P, M).
     *
     * @return array{
     *   P: ?int, M: ?int, T: int, K: ?int, total: ?int,
     *   teams: array<int, array{id:int,name:string,pairs:int,ok:bool}>,
     *   ready: bool, reason: ?string, has_results: bool,
     *   existing_matches: int, allowed: int[]
     * }
     */
    public function readiness(Category $category): array
    {
        $P = $category->trr_pairs_per_team ? (int) $category->trr_pairs_per_team : null;
        $M = $category->trr_matches_per_pair ? (int) $category->trr_matches_per_pair : null;

        $tournament = $category->tournament;
        $activeTeams = $tournament->teams()->where('is_active', true)->orderBy('name')->get();

        $counts = Pair::where('category_id', $category->id)
            ->whereNotNull('tournament_team_id')
            ->selectRaw('tournament_team_id, COUNT(*) as c')
            ->groupBy('tournament_team_id')
            ->pluck('c', 'tournament_team_id');

        $teams = [];
        $participating = [];
        foreach ($activeTeams as $t) {
            $c = (int) ($counts[$t->id] ?? 0);
            if ($c > 0) $participating[] = $t;
            $teams[] = [
                'id' => $t->id,
                'name' => $t->name,
                'pairs' => $c,
                'ok' => $P !== null && $c === $P,
            ];
        }

        $T = count($participating);
        $existing = GameMatch::where('category_id', $category->id)->count();
        $hasResults = GameMatch::where('category_id', $category->id)
            ->where(fn ($q) => $q->whereNotNull('winner_pair_id')->orWhere('state', MatchState::Confirmed->value))
            ->exists();

        $allowed = ($P !== null && $T >= 2) ? $this->planner->allowedMatchesPerPair($T, $P) : [];

        // Determine readiness + reason.
        $reason = null;
        $ready = false;
        if ($P === null || $M === null) {
            $reason = 'Configura las parejas por equipo (P) y partidos por pareja (M) en la categoría.';
        } elseif ($T < 2) {
            $reason = 'Se necesitan al menos 2 equipos con parejas registradas en esta categoría.';
        } else {
            // Every participating team must have exactly P pairs.
            $bad = array_filter($teams, fn ($x) => $x['pairs'] > 0 && $x['pairs'] !== $P);
            if ($bad) {
                $names = implode(', ', array_map(fn ($x) => "{$x['name']} ({$x['pairs']})", $bad));
                $reason = "Cada equipo debe tener exactamente {$P} parejas. Revisa: {$names}.";
            } else {
                $v = $this->planner->validate($T, $P, $M);
                if (! $v['valid']) {
                    $reason = $v['reason'];
                } else {
                    $ready = true;
                }
            }
        }

        return [
            'P' => $P, 'M' => $M, 'T' => $T,
            'K' => ($ready ? $this->planner->matchesPerTeamMeeting($T, $P, $M) : null),
            'total' => ($ready ? $this->planner->totalMatches($T, $P, $M) : null),
            'teams' => $teams,
            'ready' => $ready,
            'reason' => $reason,
            'has_results' => $hasResults,
            'existing_matches' => $existing,
            'allowed' => $allowed,
        ];
    }

    /**
     * (Re)generate fixtures for a team-RR category.
     *
     * @return array{ok: bool, error: ?string, created: int}
     */
    public function generate(Category $category): array
    {
        $r = $this->readiness($category);

        if (! $r['ready']) {
            return ['ok' => false, 'error' => $r['reason'] ?? 'La categoría no está lista para generar.', 'created' => 0];
        }
        if ($r['has_results']) {
            return ['ok' => false, 'error' => 'Ya hay resultados capturados; borra los resultados antes de regenerar el rol.', 'created' => 0];
        }

        $P = $r['P'];
        $M = $r['M'];

        // Participating teams (those with pairs), ordered by name for a stable index.
        $tournament = $category->tournament;
        $activeTeams = $tournament->teams()->where('is_active', true)->orderBy('name')->get();

        $teamPairIds = []; // [teamIndex => [slot => pairId]]
        foreach ($activeTeams as $t) {
            $pairIds = Pair::where('category_id', $category->id)
                ->where('tournament_team_id', $t->id)
                ->orderBy('id')->pluck('id')->all();
            if (count($pairIds) === 0) continue;          // not participating
            if (count($pairIds) !== $P) {
                return ['ok' => false, 'error' => "El equipo {$t->name} no tiene exactamente {$P} parejas.", 'created' => 0];
            }
            $teamPairIds[] = $pairIds;
        }

        $T = count($teamPairIds);
        if ($T < 2) {
            return ['ok' => false, 'error' => 'Se necesitan al menos 2 equipos con parejas.', 'created' => 0];
        }

        // Plan + verify (hard gate — never persist an unverified set).
        $plan = $this->planner->plan($T, $P, $M);
        if ($plan['matches'] === null) {
            return ['ok' => false, 'error' => $plan['error'] ?? $plan['reason'] ?? 'No se pudo generar el rol.', 'created' => 0];
        }

        $created = 0;
        DB::transaction(function () use ($category, $plan, $teamPairIds, &$created) {
            // Clear any existing team-RR matches (they have no groups/bracket).
            GameMatch::where('category_id', $category->id)->delete();

            foreach ($plan['matches'] as $m) {
                [$a, $b] = $m;                       // [[teamIdx,slot],[teamIdx,slot]]
                $pairA = $teamPairIds[$a[0]][$a[1]] ?? null;
                $pairB = $teamPairIds[$b[0]][$b[1]] ?? null;
                if (! $pairA || ! $pairB) {
                    throw new \RuntimeException('Índice de pareja fuera de rango al mapear el rol.');
                }
                GameMatch::create([
                    'category_id' => $category->id,
                    'group_id'    => null,
                    'round'       => null,
                    'pair_a_id'   => $pairA,
                    'pair_b_id'   => $pairB,
                    'state'       => MatchState::Scheduled->value,
                ]);
                $created++;
            }
        });

        return ['ok' => true, 'error' => null, 'created' => $created];
    }
}
