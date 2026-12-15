<?php

namespace App\Http\Controllers;

use App\Models\Circuit;
use App\Models\RankingSystem;
use App\Models\Tournament;
use App\Services\Stats\TournamentStatsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Sponsor-facing tournament statistics PDF (no Umami). Two scopes:
 *   circuit  — every tournament across all the circuit's seasons.
 *   ranking  — the tournaments feeding one ranking system (one season).
 */
class TournamentStatsController extends Controller
{
    public function __construct(private TournamentStatsService $stats) {}

    /** GET circuits/{circuit}/estadisticas — admin only. */
    public function circuit(Circuit $circuit)
    {
        abort_unless(Auth::check() && Auth::user()->isAdmin(), 403);

        $systemIds = RankingSystem::where('circuit_id', $circuit->id)->pluck('id');
        $tournaments = Tournament::whereHas('rankingSystems', fn ($q) => $q->whereIn('ranking_systems.id', $systemIds))->get();

        return $this->render(
            tournaments: $tournaments,
            title: $circuit->name,
            subtitle: 'Resumen del circuito · todas las temporadas',
            owner: $circuit->owner_label,
            filename: 'circuito-' . $circuit->slug . '-estadisticas',
        );
    }

    /** GET ranking-systems/{rankingSystem}/estadisticas — owner/admin. */
    public function ranking(RankingSystem $rankingSystem)
    {
        $this->authorizeManage($rankingSystem);

        $tournaments = $rankingSystem->tournaments()->get();
        $subtitle = $rankingSystem->season_label
            ? 'Temporada ' . $rankingSystem->season_label
            : 'Resumen del ranking';

        return $this->render(
            tournaments: $tournaments,
            title: $rankingSystem->name,
            subtitle: $subtitle,
            owner: $rankingSystem->owner_label,
            filename: 'ranking-' . $rankingSystem->id . '-estadisticas',
        );
    }

    private function render($tournaments, string $title, string $subtitle, ?string $owner, string $filename)
    {
        $data = $this->stats->forTournaments($tournaments);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('stats.pdf', [
            'stats'    => $data,
            'title'    => $title,
            'subtitle' => $subtitle,
            'owner'    => $owner,
            'generatedAt' => now('America/Mexico_City'),
        ])->setPaper('letter');

        return $pdf->download(Str::slug($filename) . '.pdf');
    }

    private function authorizeManage(RankingSystem $system): void
    {
        $user = Auth::user();
        if ($system->admin_managed) {
            abort_unless($user && $user->isAdmin(), 403);
            return;
        }
        abort_unless($user && ($system->created_by === $user->id || $user->isAdmin()), 403);
    }
}
