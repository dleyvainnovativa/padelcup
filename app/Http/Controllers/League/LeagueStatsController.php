<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\League;
use App\Services\League\LeagueStatsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** League statistics PDF (same DomPDF look as the tournament stats report). */
class LeagueStatsController extends Controller
{
    public function __construct(private LeagueStatsService $stats) {}

    public function pdf(League $league)
    {
        $u = Auth::user();
        abort_unless($u && ($u->isManager() || $u->isAdmin()), 403);
        abort_unless($league->managedBy($u), 403);

        $data = $this->stats->forLeague($league);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('stats.league-pdf', [
            'league'      => $league,
            'stats'       => $data,
            'generatedAt' => now('America/Mexico_City'),
        ])->setPaper('letter');

        return $pdf->download(Str::slug('liga-' . $league->slug . '-estadisticas') . '.pdf');
    }
}
