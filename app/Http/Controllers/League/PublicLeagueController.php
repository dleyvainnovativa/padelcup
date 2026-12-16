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

    /** GET /{league:slug} (on the subdomain) — league landing (stub for now). */
    public function show(League $league)
    {
        abort_unless($league->is_active, 404);

        return view('public.leagues.show', compact('league'));
    }
}
