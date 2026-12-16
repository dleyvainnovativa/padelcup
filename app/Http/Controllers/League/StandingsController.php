<?php

namespace App\Http\Controllers\League;

use App\Http\Controllers\Controller;
use App\Models\League;
use App\Services\League\LeagueStandingsService;
use Illuminate\Support\Facades\Auth;

/** Manager-side league standings page. */
class StandingsController extends Controller
{
    public function __construct(private LeagueStandingsService $standings) {}

    public function show(League $league)
    {
        $u = Auth::user();
        abort_unless($u && ($u->isManager() || $u->isAdmin()), 403);
        abort_unless($league->managedBy($u), 403);

        $table = $this->standings->forLeague($league);

        return view('dashboard.standings.show', compact('league', 'table'));
    }
}
