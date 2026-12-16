<?php

namespace App\Services\League;

use App\Models\League;
use App\Models\TeamFixture;

/**
 * League standings, computed on the fly from captured results (no stored table —
 * recompute is cheap and never drifts).
 *
 * DEFAULT scoring (configurable later): a team earns league points from the
 * team-vs-team FIXTURE result (who won more pair matchups): win 3, draw 1,
 * loss 0. Tiebreakers: points → fixture wins → matchup diff → set diff → game
 * diff → name.
 */
class LeagueStandingsService
{
    public int $winPoints = 3;
    public int $drawPoints = 1;
    public int $lossPoints = 0;

    public function forLeague(League $league, ?int $jornadaId = null): array
    {
        // Seed every team at zero so the table shows the whole league.
        $rows = [];
        foreach ($league->teams()->get() as $t) {
            $rows[$t->id] = [
                'team_id' => $t->id, 'name' => $t->name, 'region' => $t->region,
                'P' => 0, 'W' => 0, 'D' => 0, 'L' => 0,
                'dw' => 0, 'dl' => 0, 'sf' => 0, 'sa' => 0, 'gf' => 0, 'ga' => 0,
                'pts' => 0,
            ];
        }

        $fixtures = TeamFixture::whereHas('jornada', function ($q) use ($league, $jornadaId) {
            $q->where('league_id', $league->id);
            if ($jornadaId) $q->where('id', $jornadaId);
        })->with('matchups')->get();

        foreach ($fixtures as $f) {
            $resolved = $f->matchups->filter(fn ($m) => $m->hasResult());
            if ($resolved->isEmpty()) continue;
            if (! isset($rows[$f->home_team_id], $rows[$f->away_team_id])) continue;

            $hw = $aw = 0; $sf = $sa = $gf = $ga = 0;
            foreach ($resolved as $m) {
                $side = $m->winnerSide();
                if ($side === 'home') $hw++;
                elseif ($side === 'away') $aw++;
                $sf += (int) $m->home_sets;  $sa += (int) $m->away_sets;
                $gf += (int) $m->home_games; $ga += (int) $m->away_games;
            }

            // Home team perspective (away is the mirror).
            $this->applyFixture($rows[$f->home_team_id], $hw, $aw, $sf, $sa, $gf, $ga);
            $this->applyFixture($rows[$f->away_team_id], $aw, $hw, $sa, $sf, $ga, $gf);
        }

        $table = array_values($rows);
        usort($table, function ($a, $b) {
            return [$b['pts'], $b['W'], $b['dw'] - $b['dl'], $b['sf'] - $b['sa'], $b['gf'] - $b['ga'], $a['name']]
               <=> [$a['pts'], $a['W'], $a['dw'] - $a['dl'], $a['sf'] - $a['sa'], $a['gf'] - $a['ga'], $b['name']];
        });

        $rank = 0;
        foreach ($table as &$row) { $row['rank'] = ++$rank; }

        return $table;
    }

    private function applyFixture(array &$row, int $own, int $opp, int $sf, int $sa, int $gf, int $ga): void
    {
        $row['P']++;
        $row['dw'] += $own; $row['dl'] += $opp;
        $row['sf'] += $sf; $row['sa'] += $sa;
        $row['gf'] += $gf; $row['ga'] += $ga;

        if ($own > $opp)      { $row['W']++; $row['pts'] += $this->winPoints; }
        elseif ($own < $opp)  { $row['L']++; $row['pts'] += $this->lossPoints; }
        else                  { $row['D']++; $row['pts'] += $this->drawPoints; }
    }
}
