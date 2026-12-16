<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\Jornada;
use App\Models\League;
use App\Models\LeaguePair;
use App\Models\PairMatchup;
use App\Models\TeamFixture;
use App\Services\League\FixtureGenerator;
use App\Services\League\LeagueScheduler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Manager-side fixtures, pair matchups and calendar generation for a jornada.
 */
class FixtureController extends Controller
{
    public function __construct(
        private FixtureGenerator $generator,
        private LeagueScheduler $scheduler,
    ) {}

    private function guard(League $league, Jornada $jornada): void
    {
        $u = Auth::user();
        abort_unless($u && ($u->isManager() || $u->isAdmin()), 403);
        abort_unless($league->managedBy($u), 403);
        abort_unless($jornada->league_id === $league->id, 404);
    }

    public function generate(League $league, Jornada $jornada)
    {
        $this->guard($league, $jornada);

        $res = $this->generator->roundRobin($jornada);

        return back()->with('status', "Round-robin generado: {$res['fixtures']} enfrentamientos en {$res['rounds']} rondas.");
    }

    public function storeFixture(Request $request, League $league, Jornada $jornada)
    {
        $this->guard($league, $jornada);

        $data = $request->validate([
            'home_team_id' => ['required', 'integer', 'different:away_team_id'],
            'away_team_id' => ['required', 'integer'],
        ]);

        $teamIds = $league->teams()->pluck('id')->all();
        foreach ([$data['home_team_id'], $data['away_team_id']] as $tid) {
            abort_unless(in_array((int) $tid, $teamIds, true), 422);
        }

        $jornada->fixtures()->create([
            'home_team_id' => $data['home_team_id'],
            'away_team_id' => $data['away_team_id'],
        ]);

        return back()->with('status', 'Enfrentamiento agregado.');
    }

    public function destroyFixture(League $league, Jornada $jornada, TeamFixture $fixture)
    {
        $this->guard($league, $jornada);
        abort_unless($fixture->jornada_id === $jornada->id, 404);

        $fixture->delete();

        return redirect()->route('leagues.jornadas.show', [$league, $jornada])
            ->with('status', 'Enfrentamiento eliminado.');
    }

    public function showFixture(League $league, Jornada $jornada, TeamFixture $fixture)
    {
        $this->guard($league, $jornada);
        abort_unless($fixture->jornada_id === $jornada->id, 404);

        $fixture->load(['homeTeam', 'awayTeam', 'matchups.homePair.player1', 'matchups.homePair.player2',
            'matchups.awayPair.player1', 'matchups.awayPair.player2']);

        $pairsByTeam = LeaguePair::where('jornada_id', $jornada->id)
            ->whereIn('team_id', [$fixture->home_team_id, $fixture->away_team_id])
            ->with(['player1:id,name', 'player2:id,name'])
            ->get()->groupBy('team_id');

        return view('dashboard.fixtures.show', compact('league', 'jornada', 'fixture', 'pairsByTeam'));
    }

    public function addMatchup(Request $request, League $league, Jornada $jornada, TeamFixture $fixture)
    {
        $this->guard($league, $jornada);
        abort_unless($fixture->jornada_id === $jornada->id, 404);

        $data = $request->validate([
            'home_pair_id'   => ['required', 'integer'],
            'away_pair_id'   => ['required', 'integer'],
            'category_label' => ['nullable', 'string', 'max:80'],
        ]);

        $home = LeaguePair::where('jornada_id', $jornada->id)->where('team_id', $fixture->home_team_id)->find($data['home_pair_id']);
        $away = LeaguePair::where('jornada_id', $jornada->id)->where('team_id', $fixture->away_team_id)->find($data['away_pair_id']);

        if (! $home || ! $away) {
            return back()->withErrors(['matchup' => 'Las parejas deben pertenecer a los equipos del enfrentamiento.']);
        }

        $fixture->matchups()->create([
            'jornada_id'     => $jornada->id,
            'home_pair_id'   => $home->id,
            'away_pair_id'   => $away->id,
            'category_label' => $data['category_label'] ?: $home->category_label,
        ]);

        return back()->with('status', 'Duelo de parejas agregado.');
    }

    public function removeMatchup(League $league, Jornada $jornada, TeamFixture $fixture, PairMatchup $matchup)
    {
        $this->guard($league, $jornada);
        abort_unless($fixture->jornada_id === $jornada->id && $matchup->team_fixture_id === $fixture->id, 404);

        $matchup->delete();

        return back()->with('status', 'Duelo eliminado.');
    }

    /** Batch-save pair-matchup results for a fixture. */
    public function saveResults(Request $request, League $league, Jornada $jornada, TeamFixture $fixture)
    {
        $this->guard($league, $jornada);
        abort_unless($fixture->jornada_id === $jornada->id, 404);

        $request->validate([
            'results'               => ['nullable', 'array'],
            'results.*.home_sets'   => ['nullable', 'integer', 'min:0', 'max:9'],
            'results.*.away_sets'   => ['nullable', 'integer', 'min:0', 'max:9'],
            'results.*.home_games'  => ['nullable', 'integer', 'min:0', 'max:99'],
            'results.*.away_games'  => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);

        $matchups = $fixture->matchups()->get()->keyBy('id');

        foreach ((array) $request->input('results', []) as $mid => $r) {
            $m = $matchups->get((int) $mid);
            if (! $m) continue;

            $hs = $r['home_sets'] ?? null;
            $as = $r['away_sets'] ?? null;
            $hg = $r['home_games'] ?? null;
            $ag = $r['away_games'] ?? null;

            // All blank → clear the result.
            if ($hs === null && $as === null && $hg === null && $ag === null) {
                $m->update(['home_sets' => null, 'away_sets' => null, 'home_games' => null, 'away_games' => null, 'reported_at' => null]);
                continue;
            }

            $m->update([
                'home_sets'   => $hs,
                'away_sets'   => $as,
                'home_games'  => $hg,
                'away_games'  => $ag,
                'reported_at' => ($hs !== null && $as !== null) ? now() : null,
            ]);
        }

        return back()->with('status', 'Resultados guardados.');
    }

    public function schedule(League $league, Jornada $jornada)
    {
        $this->guard($league, $jornada);

        $res = $this->scheduler->schedule($jornada);

        if ($res['total'] === 0) {
            return back()->withErrors(['schedule' => 'No hay duelos de parejas que calendarizar. Arma los duelos dentro de cada enfrentamiento primero.']);
        }

        $jornada->update(['status' => Jornada::CALENDARIZADA]);

        $msg = "Calendario generado: {$res['scheduled']}/{$res['total']} duelos programados.";
        $redirect = back()->with('status', $msg);
        if (! empty($res['unscheduled'])) {
            $redirect->with('schedule_warnings', $res['unscheduled']);
        }
        return $redirect;
    }
}
