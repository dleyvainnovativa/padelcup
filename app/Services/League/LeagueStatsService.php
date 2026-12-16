<?php

namespace App\Services\League;

use App\Models\Jornada;
use App\Models\League;
use App\Models\LeaguePair;
use App\Models\PairMatchup;
use App\Models\Player;
use App\Models\TeamFixture;
use Illuminate\Support\Facades\DB;

/**
 * League-wide statistics for the stats PDF (mirrors the tournament stats pattern
 * from adición #4, but over league entities).
 */
class LeagueStatsService
{
    public function __construct(private LeagueStandingsService $standings) {}

    public function forLeague(League $league): array
    {
        $teams = $league->teams()->get();
        $teamIds = $teams->pluck('id');

        // Unique players across all rosters (dedup by normalized name).
        $playerIds = DB::table('team_players')->whereIn('team_id', $teamIds)->pluck('player_id')->unique();
        $uniquePlayers = Player::whereIn('id', $playerIds)->distinct()->pluck('normalized_name')->filter()->unique()->count();

        $jornadas = $league->jornadas()->get();
        $jIds = $jornadas->pluck('id');

        $fixtures = TeamFixture::whereIn('jornada_id', $jIds)->count();
        $pairs = LeaguePair::whereIn('jornada_id', $jIds)->count();

        $matchups = PairMatchup::whereIn('jornada_id', $jIds)->get(['home_sets', 'away_sets', 'home_games', 'away_games', 'reported_at']);
        $played = $matchups->filter(fn ($m) => $m->reported_at !== null && $m->home_sets !== null && $m->away_sets !== null);
        $sets = $played->sum(fn ($m) => (int) $m->home_sets + (int) $m->away_sets);
        $games = $played->sum(fn ($m) => (int) $m->home_games + (int) $m->away_games);

        $starts = $jornadas->pluck('starts_on')->filter();
        $ends = $jornadas->pluck('ends_on')->filter();

        $table = $this->standings->forLeague($league);
        $leader = $table[0] ?? null; // already sorted; top row

        return [
            'teams'           => $teams->count(),
            'regions'         => $teams->pluck('region')->filter()->unique()->count(),
            'unique_players'  => $uniquePlayers,
            'jornadas'        => $jornadas->count(),
            'jornadas_done'   => $jornadas->where('status', Jornada::CALENDARIZADA)->count(),
            'fixtures'        => $fixtures,
            'pairs'           => $pairs,
            'matchups_total'  => $matchups->count(),
            'matchups_played' => $played->count(),
            'sets'            => $sets,
            'games'           => $games,
            'date_from'       => $starts->min(),
            'date_to'         => $ends->max(),
            'standings'       => array_slice($table, 0, 8),
            'leader'          => $leader && $leader['P'] > 0 ? $leader : null,
        ];
    }
}
