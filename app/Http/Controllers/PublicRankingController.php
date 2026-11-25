<?php

namespace App\Http\Controllers;

use App\Models\RankingSystem;
use App\Services\Ranking\RankingLeaderboard;
use Illuminate\Http\Request;

/**
 * Public leaderboard — tournament → category, plus cross-tournament summary.
 *
 * Default landing is the "Resumen" (summary) view. The player-list board is
 * shown once the visitor navigates into it (a ?cat= / ?tournament= param, or an
 * explicit ?view other than summary). That board ships EVERY category board for
 * the current tournament scope so the category filter and name search run
 * instantly in the browser (rankingFilter.js); the chips keep real ?cat= links
 * so they still work server-side with JavaScript off.
 */
class PublicRankingController extends Controller
{
    public function __construct(private RankingLeaderboard $leaderboard) {}

    public function show(Request $request, RankingSystem $rankingSystem)
    {
        abort_unless($rankingSystem->is_active, 404);

        // Default to the summary unless the visitor has navigated into a board
        // (picked a category/tournament) or asked for a non-summary view.
        $view = $request->query('view');
        $wantsBoard = $request->has('cat') || $request->has('tournament')
            || ($view !== null && $view !== 'summary' && $view !== '');

        if ($view === 'summary' || ! $wantsBoard) {
            return view('public.rankings.summary', [
                'system'     => $rankingSystem,
                'categories' => $this->leaderboard->categories($rankingSystem),
                'combined'   => $this->leaderboard->forSystem($rankingSystem),
                'byCategory' => $this->leaderboard->byCategory($rankingSystem),
            ]);
        }

        $tournaments = $this->leaderboard->tournaments($rankingSystem);

        $tParam = $request->query('tournament', 'all');
        $tId = ($tParam === 'all' || $tParam === '') ? null : (int) $tParam;
        if ($tId && ! $tournaments->firstWhere('id', $tId)) $tId = null;
        $tLabel = $tId ? ($tournaments->firstWhere('id', $tId)['name'] ?? null) : null;

        $categories = $this->leaderboard->categories($rankingSystem, $tId);

        // Build every board once: General first, then one per category (scoped
        // to the selected tournament). Each entry: ['cat','label','board'].
        $boards = [[
            'cat'   => 'all',
            'label' => 'General',
            'board' => $this->leaderboard->forSystem($rankingSystem, false, $tId),
        ]];
        foreach ($this->leaderboard->byCategory($rankingSystem, false, $tId) as $key => $entry) {
            $boards[] = [
                'cat'   => $key,
                'label' => $entry['label'],
                'board' => $entry['board'],
            ];
        }

        // Which board starts visible (JS can switch without a reload; no-JS keeps this one).
        $cat = $request->query('cat', 'all');
        $validCats = array_column($boards, 'cat');
        if (! in_array($cat, $validCats, true)) $cat = 'all';
        $catLabel = collect($boards)->firstWhere('cat', $cat)['label'] ?? 'General';

        return view('public.rankings.show', [
            'system'          => $rankingSystem,
            'boards'          => $boards,
            'tournaments'     => $tournaments,
            'categories'      => $categories,
            'activeTour'      => $tId ? (string) $tId : 'all',
            'activeTourLabel' => $tLabel,
            'activeCat'       => $cat,
            'activeLabel'     => $catLabel,
        ]);
    }
}
