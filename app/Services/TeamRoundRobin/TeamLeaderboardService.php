<?php

namespace App\Services\TeamRoundRobin;

use App\Enums\CategoryFormat;
use App\Enums\MatchState;
use App\Models\Category;
use App\Models\GameMatch;
use App\Models\Tournament;
use Illuminate\Support\Collection;

/**
 * Team leaderboards for a team event. The winner of each confirmed match earns
 * its frozen time-window points (team_points, default 1) for their team. Two
 * views: the aggregate per-team board, and per-category standings.
 */
class TeamLeaderboardService
{
    /** Team-RR categories of a tournament. */
    public function categories(Tournament $tournament): Collection
    {
        return $tournament->categories()
            ->where('format', CategoryFormat::TeamRoundRobin->value)
            ->orderBy('name')->get();
    }

    /** Aggregate standings across every team-RR category. */
    public function forTournament(Tournament $tournament): array
    {
        $categoryIds = $this->categories($tournament)->pluck('id')->all();
        if (empty($categoryIds)) {
            return [];
        }
        return $this->tally(
            $this->confirmedMatches($categoryIds),
            $tournament->teams()->get()->keyBy('id')
        );
    }

    /** Standings within a single category. */
    public function forCategory(Category $category): array
    {
        return $this->tally(
            $this->confirmedMatches([$category->id]),
            $category->tournament->teams()->get()->keyBy('id')
        );
    }

    private function confirmedMatches(array $categoryIds): Collection
    {
        return GameMatch::whereIn('category_id', $categoryIds)
            ->where('state', MatchState::Confirmed->value)
            ->whereNotNull('winner_pair_id')
            ->with(['pairA:id,tournament_team_id', 'pairB:id,tournament_team_id'])
            ->get();
    }

    /**
     * Fold matches into per-team rows.
     * @return array<int, array{team: \App\Models\TournamentTeam, points:int, wins:int, played:int}>
     */
    private function tally(Collection $matches, Collection $teamsById): array
    {
        $rows = []; // teamId => [points, wins, played]

        $touch = function (&$rows, $teamId) {
            if ($teamId && ! isset($rows[$teamId])) {
                $rows[$teamId] = ['points' => 0, 'wins' => 0, 'played' => 0];
            }
        };

        foreach ($matches as $m) {
            $teamA = $m->pairA?->tournament_team_id;
            $teamB = $m->pairB?->tournament_team_id;
            $touch($rows, $teamA);
            $touch($rows, $teamB);
            if ($teamA) $rows[$teamA]['played']++;
            if ($teamB) $rows[$teamB]['played']++;

            $winnerTeam = $m->winner_pair_id === $m->pair_a_id ? $teamA
                        : ($m->winner_pair_id === $m->pair_b_id ? $teamB : null);
            if ($winnerTeam) {
                $rows[$winnerTeam]['points'] += (int) ($m->team_points ?? PointWindowService::DEFAULT_POINTS);
                $rows[$winnerTeam]['wins']++;
            }
        }

        $out = [];
        foreach ($rows as $teamId => $r) {
            $team = $teamsById->get($teamId);
            if (! $team) continue; // team deleted
            $out[] = ['team' => $team] + $r;
        }

        usort($out, fn ($a, $b) =>
            $b['points'] <=> $a['points']
            ?: $b['wins'] <=> $a['wins']
            ?: strcmp($a['team']->name, $b['team']->name)
        );

        return $out;
    }
}
