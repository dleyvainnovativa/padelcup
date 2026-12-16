<?php

namespace App\Services\League;

use App\Models\Jornada;
use App\Models\TeamFixture;
use Illuminate\Support\Facades\DB;

/**
 * Single round-robin team fixtures for a jornada (circle method). Odd team
 * counts get a bye each round. Regenerating replaces the jornada's fixtures.
 */
class FixtureGenerator
{
    /** @return array{rounds:int, fixtures:int} */
    public function roundRobin(Jornada $jornada): array
    {
        $teamIds = $jornada->league->teams()->where('is_active', true)->orderBy('id')->pluck('id')->all();

        return DB::transaction(function () use ($jornada, $teamIds) {
            // Replace existing fixtures (and their matchups via cascade).
            TeamFixture::where('jornada_id', $jornada->id)->delete();

            $ids = $teamIds;
            $bye = null;
            if (count($ids) % 2 === 1) {
                $ids[] = $bye; // odd → phantom team = bye
            }

            $n = count($ids);
            if ($n < 2) {
                return ['rounds' => 0, 'fixtures' => 0];
            }

            $rounds = $n - 1;
            $half = intdiv($n, 2);
            $arr = $ids;
            $created = 0;

            for ($r = 0; $r < $rounds; $r++) {
                for ($i = 0; $i < $half; $i++) {
                    $home = $arr[$i];
                    $away = $arr[$n - 1 - $i];
                    if ($home !== null && $away !== null) {
                        // Alternate home/away by round for fairness.
                        [$h, $a] = $r % 2 === 0 ? [$home, $away] : [$away, $home];
                        TeamFixture::create([
                            'jornada_id'   => $jornada->id,
                            'home_team_id' => $h,
                            'away_team_id' => $a,
                            'round'        => $r + 1,
                        ]);
                        $created++;
                    }
                }
                // Rotate: fix index 0, rotate the rest.
                $fixed = $arr[0];
                $rest = array_slice($arr, 1);
                array_unshift($rest, array_pop($rest));
                $arr = array_merge([$fixed], $rest);
            }

            return ['rounds' => $rounds, 'fixtures' => $created];
        });
    }
}
