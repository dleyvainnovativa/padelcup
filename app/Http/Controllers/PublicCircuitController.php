<?php

namespace App\Http\Controllers;

use App\Models\Circuit;
use App\Models\RankingSystem;
use Illuminate\Http\Request;

/**
 * Public "Circuitos".
 *
 *  - A CIRCUIT is the umbrella series; its public page (/circuitos/{slug})
 *    opens on the default season and offers a switcher for the others.
 *  - A STANDALONE ranking system (no circuit) still shows as its own entry,
 *    exactly as before, at /circuitos/{id}. Legacy links keep working; a
 *    ranking system that has since joined a circuit redirects to the circuit
 *    page positioned on that season.
 */
class PublicCircuitController extends Controller
{
    /** GET /circuitos */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));

        // Circuit parents (active, with at least one season).
        $circuits = Circuit::query()
            ->where('is_active', true)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->with('seasons')
            ->orderBy('name')
            ->get()
            ->filter(fn (Circuit $c) => $c->defaultSeason() !== null)
            ->values();

        // Standalone ranking systems (not grouped into a circuit) — as before.
        $standalone = RankingSystem::query()
            ->where('is_active', true)
            ->whereNull('circuit_id')
            ->has('tournaments')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->withCount('tournaments')
            ->orderBy('name')
            ->get();

        return view('public.circuits.index', compact('circuits', 'standalone', 'search'));
    }

    /** GET /circuitos/{circuit:slug} — the circuit parent page with switcher. */
    public function showCircuit(Circuit $circuit, Request $request)
    {
        abort_unless($circuit->is_active, 404);

        $circuit->load('seasons');
        $seasons = $circuit->seasons->where('is_active', true)->values();
        abort_if($seasons->isEmpty(), 404);

        // Chosen season: ?temporada=id if it belongs here & is active, else default.
        $requested = (int) $request->query('temporada', 0);
        $current = $seasons->firstWhere('id', $requested)
            ?? $circuit->defaultSeason()
            ?? $seasons->first();
        // defaultSeason() may return an inactive season in edge cases — keep public to active.
        if (! $seasons->contains('id', $current->id)) {
            $current = $seasons->first();
        }

        [$active, $past] = $this->splitTournaments($current);

        return view('public.circuits.circuit', [
            'circuit' => $circuit,
            'seasons' => $seasons,
            'current' => $current,
            'active'  => $active,
            'past'    => $past,
        ]);
    }

    /** GET /circuitos/{rankingSystem} — standalone/legacy single-system page. */
    public function show(RankingSystem $rankingSystem)
    {
        abort_unless($rankingSystem->is_active, 404);

        // If it has joined a circuit, send old links to the unified page.
        if ($rankingSystem->circuit_id) {
            $circuit = Circuit::find($rankingSystem->circuit_id);
            if ($circuit && $circuit->is_active) {
                return redirect()->route('public.circuits.show', [
                    'circuit'   => $circuit->slug,
                    'temporada' => $rankingSystem->id,
                ]);
            }
        }

        [$active, $past] = $this->splitTournaments($rankingSystem);

        return view('public.circuits.show', [
            'system' => $rankingSystem,
            'active' => $active,
            'past'   => $past,
        ]);
    }

    /** Linked tournaments split into active/upcoming vs finished. */
    private function splitTournaments(RankingSystem $system): array
    {
        $tournaments = $system->tournaments()->withCount('categories')->get();
        $today = now()->startOfDay();

        $active = $tournaments
            ->filter(fn ($t) => blank($t->ends_on) || $t->ends_on->gte($today))
            ->sortBy('starts_on')->values();
        $past = $tournaments
            ->filter(fn ($t) => filled($t->ends_on) && $t->ends_on->lt($today))
            ->sortByDesc('starts_on')->values();

        return [$active, $past];
    }
}
