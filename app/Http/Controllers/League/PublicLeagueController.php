<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\League;

/**
 * Public league pages served on the league subdomain (liga.voleo.mx).
 * Phase 0: a directory of active leagues and a landing stub. Teams, calendar
 * and standings fill this in later phases.
 */
class PublicLeagueController extends Controller
{
    /** GET / (on the subdomain) — directory of active leagues. */
    public function index()
    {
        $leagues = League::active()->orderBy('name')->get();

        return view('public.leagues.index', compact('leagues'));
    }

    /** GET /{league:slug} (on the subdomain) — league landing + scheduled jornadas. */
    public function show(League $league)
    {
        abort_unless($league->is_active, 404);

        $jornadas = $league->jornadas()
            ->where('status', \App\Models\Jornada::CALENDARIZADA)
            ->orderByDesc('starts_on')->get();

        $standings = app(\App\Services\League\LeagueStandingsService::class)->forLeague($league);

        $teams = $league->teams()->where('is_active', true)->withCount('players')->get();

        return view('public.leagues.show', compact('league', 'jornadas', 'standings', 'teams'));
    }

    /** GET /{league:slug}/jornada/{jornada} — public calendar for a jornada. */
    public function jornada(League $league, \App\Models\Jornada $jornada)
    {
        abort_unless($league->is_active, 404);
        abort_unless($jornada->league_id === $league->id, 404);
        abort_unless($jornada->status === \App\Models\Jornada::CALENDARIZADA, 404);

        $matchups = \App\Models\PairMatchup::where('jornada_id', $jornada->id)
            ->whereNotNull('scheduled_day')
            ->with(['homePair.player1:id,name', 'homePair.player2:id,name',
                    'awayPair.player1:id,name', 'awayPair.player2:id,name',
                    'fixture.homeTeam:id,name', 'fixture.awayTeam:id,name'])
            ->orderBy('scheduled_day')->orderBy('start_time')->orderBy('court')
            ->get()
            ->groupBy(fn ($m) => $m->scheduled_day->toDateString());

        return view('public.leagues.jornada', compact('league', 'jornada', 'matchups'));
    }
}
