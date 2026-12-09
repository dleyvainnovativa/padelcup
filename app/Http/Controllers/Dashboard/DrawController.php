<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\CategoryFormat;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Tournament;
use App\Services\Ranking\RankingLeaderboard;
use App\Services\Tournament\BracketService;
use App\Services\Tournament\GroupGenerationService;
use App\Services\Tournament\StandingsService;
use Illuminate\Http\Request;

class DrawController extends Controller
{
    public function __construct(
        private GroupGenerationService $groups,
        private BracketService $brackets,
        private StandingsService $standings,
        private RankingLeaderboard $leaderboard,
    ) {}

    /**
     * Seed the GROUP PHASE by ranking points. Group phase only — the bracket
     * seed is never touched here. Two modes:
     *   full  — "Sembrar grupos completos": (re)generate every group,
     *           distributing all pairs serpentine by strength.
     *   heads — "Sembrar cabezas de grupo": seat the top-N pairs as the head
     *           of each existing group; every other pair stays put.
     * Pair strength = sum of both partners' points in the tournament's assigned
     * ranking (a player not on the board counts as 0). Pre-lock, no results.
     */
    public function seedGroups(Request $request, Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);
        abort_if($tournament->isLocked(), 403, 'El torneo ya inició; no se puede sembrar.');

        $data = $request->validate([
            'mode' => ['required', 'in:heads,full'],
            'ranking_system_id' => ['required', 'integer'],
        ]);

        // The ranking must be one actually assigned to this tournament.
        $system = $tournament->rankingSystems()
            ->where('ranking_systems.id', $data['ranking_system_id'])->first();
        abort_unless($system, 422, 'El ranking indicado no está asignado a este torneo.');

        // Reseeding would scramble anything already played — block it.
        $hasResults = \App\Models\GameMatch::where('category_id', $category->id)
            ->whereNotNull('group_id')->whereNotNull('winner_pair_id')->exists();
        if ($hasResults) {
            return back()->withErrors(['seed' => 'No se puede sembrar: ya hay resultados en los grupos de esta categoría.']);
        }

        // normalized_name → points from the assigned ranking's leaderboard.
        // (Summed per normalized name so it holds for owner-agnostic/global
        // rankings too, where a name may appear across managers.)
        $pointsByNorm = [];
        foreach ($this->leaderboard->forSystem($system) as $row) {
            $norm = $row['_norm'] ?? null;
            if ($norm === null) continue;
            $pointsByNorm[$norm] = ($pointsByNorm[$norm] ?? 0) + (int) ($row['points'] ?? 0);
        }

        $strengthFor = function (\App\Models\Pair $p) use ($pointsByNorm): int {
            $s = 0;
            foreach ([$p->player1, $p->player2] as $pl) {
                if ($pl) $s += $pointsByNorm[$pl->normalized_name] ?? 0;
            }
            return $s;
        };

        if ($data['mode'] === 'full') {
            $pairs = $category->poolPairs()->with(['player1', 'player2'])->get();
            if ($pairs->count() < 2) {
                return back()->withErrors(['seed' => 'Se necesitan al menos 2 parejas confirmadas.']);
            }
            $strengths = $pairs->mapWithKeys(fn($p) => [$p->id => $strengthFor($p)])->all();
            $result = $this->groups->generateSeeded($category, $pairs, $strengths);
            $msg = 'Grupos sembrados por ranking (siembra completa).';
        } else {
            // heads — strengths over every pair in the category (placed + pool).
            $pairs = \App\Models\Pair::where('category_id', $category->id)
                ->with(['player1', 'player2'])->get();
            $strengths = $pairs->mapWithKeys(fn($p) => [$p->id => $strengthFor($p)])->all();
            $result = $this->groups->seedHeads($category, $strengths);
            $msg = 'Cabezas de grupo sembradas por ranking.';
        }

        $redirect = redirect()
            ->route('draw.groups', [$tournament, $category])
            ->with('status', $msg);

        if (! empty($result['warnings'])) {
            $redirect->with('seed_warnings', $result['warnings']);
        }
        return $redirect;
    }

    /** Move a pair between groups or to/from the unassigned pool (pre-lock). */
    public function movePair(Request $request, Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);
        abort_if($tournament->isLocked(), 403, 'El torneo ya inició; no se pueden mover parejas.');

        $data = $request->validate([
            'pair_id' => ['required', 'integer'],
            // 0 (or null) means the unassigned pool on either end.
            'from_group_id' => ['nullable', 'integer'],
            'to_group_id' => ['nullable', 'integer'],
        ]);

        $pair = \App\Models\Pair::findOrFail($data['pair_id']);
        abort_unless($pair->category_id === $category->id, 404);

        $from = ! empty($data['from_group_id'])
            ? \App\Models\Group::where('category_id', $category->id)->findOrFail($data['from_group_id'])
            : null;
        $to = ! empty($data['to_group_id'])
            ? \App\Models\Group::where('category_id', $category->id)->findOrFail($data['to_group_id'])
            : null;

        // No-op if both ends are the pool.
        if (! $from && ! $to) {
            return response()->json(['ok' => true, 'warning' => null]);
        }

        // If moving out of a group, the pair must actually be in it.
        if ($from) {
            abort_unless($from->pairs()->where('pairs.id', $pair->id)->exists(), 422, 'La pareja no está en el grupo de origen.');
        }

        $result = $this->groups->movePair($pair, $from, $to);

        return response()->json(['ok' => true, 'warning' => $result['warning']]);
    }

    public function reorderGroup(Request $request, Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);
        abort_if($tournament->isLocked(), 403, 'El torneo ya inició; no se pueden reordenar las parejas.');

        $data = $request->validate([
            'group_id' => ['required', 'integer'],
            'pair_ids' => ['required', 'array', 'min:1'],
            'pair_ids.*' => ['integer'],
            'confirm' => ['sometimes', 'boolean'],
        ]);

        $group = \App\Models\Group::where('category_id', $category->id)
            ->findOrFail($data['group_id']);

        $result = $this->groups->reorderPairs(
            $group,
            $data['pair_ids'],
            (bool) ($data['confirm'] ?? false),
        );

        // Mexicano group with existing scores, no confirm yet → ask the UI to warn.
        if (! empty($result['needs_confirm'])) {
            return response()->json([
                'ok' => false,
                'needs_confirm' => true,
                'message' => 'Este grupo ya tiene resultados. Reordenar cambiará los enfrentamientos y se perderán los marcadores de este grupo. ¿Continuar?',
            ], 409);
        }

        if (empty($result['ok'])) {
            return response()->json([
                'ok' => false,
                'warning' => $result['warning'] ?? 'No se pudo reordenar.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'rebuilt' => $result['rebuilt'] ?? false,
            'warning' => $result['warning'] ?? null,
        ]);
    }

    /**
     * Reorder the GROUPS of a category (not the pairs inside them) — this is what
     * sets each group's letter, since the letter is derived from `position`.
     * Renames + repositions only: matches keep their group_id and the bracket's
     * positional seed labels re-resolve consistently, so NOTHING is unscheduled.
     * Allowed on a locked (started) tournament on purpose — relabeling must not
     * drop matches.
     */
    public function reorderGroups(Request $request, Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        $data = $request->validate([
            'group_ids' => ['required', 'array', 'min:1'],
            'group_ids.*' => ['integer'],
        ]);

        $groups = $category->groups()->get()->keyBy('id');
        $ids = array_map('intval', $data['group_ids']);

        // The posted list must be exactly this category's groups, once each.
        if (count($ids) !== $groups->count()
            || count(array_unique($ids)) !== count($ids)
            || array_diff($ids, $groups->keys()->all())
        ) {
            return response()->json([
                'ok' => false,
                'warning' => 'La lista de grupos no coincide con la categoría.',
            ], 422);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($ids, $groups) {
            // (category_id, position) is a plain index, not unique, so positions
            // can be assigned directly — no parking pass, and nothing to overflow
            // the unsignedSmallInteger column.
            foreach ($ids as $index => $gid) {
                $g = $groups[$gid];
                $g->position = $index;
                $g->name = \App\Support\GroupLetter::name($index);
                $g->save();
            }
        });

        // Warn (never block): relabeling a bracket that already has results only
        // changes the displayed letters, not the pairs already bound into it.
        $warning = null;
        if ($category->format->hasBracket()) {
            $confirmed = \App\Models\GameMatch::where('category_id', $category->id)
                ->whereNull('group_id')
                ->where('state', \App\Enums\MatchState::Confirmed)
                ->count();
            if ($confirmed > 0) {
                $warning = 'La llave ya tiene resultados; se actualizaron las letras, revisa que los cruces sigan correctos.';
            }
        }

        return response()->json(['ok' => true, 'warning' => $warning]);
    }

    /** Group generation preview (no writes). */
    public function previewGroups(Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        $pairs = $category->poolPairs()->with(['player1', 'player2'])->get();
        $preview = $this->groups->preview($category, $pairs);

        return view('dashboard.groups.preview', compact('tournament', 'category', 'preview', 'pairs'));
    }

    /** Commit groups + round-robin matches (pre-lock only). */
    public function generateGroups(Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);
        abort_if($tournament->isLocked(), 403, 'El torneo ya inició; no se pueden regenerar los grupos.');

        $pairs = $category->poolPairs()->with(['player1', 'player2'])->get();

        if ($pairs->count() < 2) {
            return back()->withErrors(['draw' => 'Se necesitan al menos 2 parejas confirmadas.']);
        }

        $this->groups->generate($category, $pairs);

        return redirect()
            ->route('draw.groups', [$tournament, $category])
            ->with('status', 'Grupos y partidos generados.');
    }

    /** Show groups + current standings. */
    public function groups(Tournament $tournament, Category $category)
    {
        $this->authorize('view', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        $groups = $category->groups()->with('pairs.player1', 'pairs.player2')->get();
        $standings = $groups->mapWithKeys(fn($g) => [$g->id => $this->standings->forGroup($g)]);
        $unassigned = $this->groups->unassignedPairs($category);

        // Ranking seeding (group phase): offered only when the tournament has a
        // ranking assigned, the draw isn't locked, and no group has results yet.
        $rankingSystems = $tournament->rankingSystems()->get(['ranking_systems.id', 'ranking_systems.name']);
        $hasGroupResults = \App\Models\GameMatch::where('category_id', $category->id)
            ->whereNotNull('group_id')->whereNotNull('winner_pair_id')->exists();
        $canSeed = ! $tournament->isLocked() && $rankingSystems->isNotEmpty() && ! $hasGroupResults;

        return view('dashboard.groups.index', compact(
            'tournament', 'category', 'groups', 'standings', 'unassigned',
            'rankingSystems', 'canSeed', 'hasGroupResults'
        ));
    }

    /** Build the elimination bracket (elimination or hybrid). */
    public function buildBracket(Request $request, Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        // Hybrid (Grupos → eliminación) needs groups before a bracket can be
        // seeded from them. Without this guard the qualifier path builds an empty
        // bracket and throws a 500.
        if ($category->format === CategoryFormat::Hybrid && $category->groups()->count() === 0) {
            return redirect()->route('draw.bracket', [$tournament, $category])
                ->withErrors(['bracket' => 'Esta categoría es «Grupos → eliminación» pero aún no tiene grupos. Genera los grupos primero, o cambia la categoría a solo eliminación.']);
        }

        try {
        if ($category->format === CategoryFormat::Hybrid) {
            // Overall-seeded: build the rank-labeled bracket (O1..ON → "1º, 2º…").
            // The structure + schedule are fixed; occupants project live from the
            // overall table and bind automatically when groups finish
            // (ResultController::maybeBindBracket). No reseed that moves positions.
            if ($category->usesOverallSeeding()) {
                $this->brackets->buildPositional($category); // delegates to the overall builder
                $tieBroken = false;
                if ($this->brackets->groupsComplete($category)) {
                    $tieBroken = ! empty($this->brackets->bindQualifiers($category)['tie_broken']);
                }
                $msg = 'Llave por tabla general generada. Las posiciones (1º, 2º…) salen de la tabla general y se actualizan con cada resultado; se asignan solas al terminar los grupos.';
                if ($tieBroken) {
                    $msg .= ' Nota: se desempató la última posición de clasificados extra por los criterios de desempate; revisa la llave.';
                }
                return redirect()->route('draw.bracket', [$tournament, $category])->with('status', $msg);
            }

            // Group-position seeding (A1/B2…): positional preview, bind at completion.
            if (! $this->brackets->groupsComplete($category)) {
                $this->brackets->buildPositional($category);
                return redirect()->route('draw.bracket', [$tournament, $category])
                    ->with('status', 'Llave preliminar generada con posiciones (A1, B2…). Las parejas se asignarán al terminar los grupos. Puedes intercambiar posiciones antes de que inicien.');
            }

            $result = $this->brackets->qualifiers($category);

            // Unresolved boundary tie → ask the manager to choose.
            if ($result['tie']) {
                if ($request->filled('resolved')) {
                    $chosen = array_map('intval', $request->input('resolved', []));
                    $seeds = $this->mergeResolvedTie($result, $chosen);
                    $this->brackets->build($category, $seeds);
                    return redirect()->route('draw.bracket', [$tournament, $category])
                        ->with('status', 'Llave generada.');
                }

                return view('dashboard.brackets.resolve-tie', [
                    'tournament' => $tournament,
                    'category' => $category,
                    'tie' => $result['tie'],
                ]);
            }

            $this->brackets->build($category, $result['qualifiers']);
        } else {
            // Pure elimination: seed by registration order (or manual seed later).
            $seedIds = $category->poolPairs()->orderBy('seed')->pluck('id')->all();
            $this->brackets->build($category, $seedIds);
        }

        return redirect()
            ->route('draw.bracket', [$tournament, $category])
            ->with('status', 'Llave generada.');
        } catch (\RuntimeException $e) {
            // Domain errors (too few pairs, missing group config, …) become a
            // friendly flash instead of a 500 page.
            return redirect()->route('draw.bracket', [$tournament, $category])
                ->withErrors(['bracket' => $e->getMessage()]);
        }
    }

    /** Swap two round-1 bracket slots (manual seeding adjustment). */
    public function swapBracket(Request $request, Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        $data = $request->validate([
            'match_a' => ['required', 'integer'],
            'side_a' => ['required', 'in:a,b'],
            'match_b' => ['required', 'integer'],
            'side_b' => ['required', 'in:a,b'],
        ]);

        $a = \App\Models\GameMatch::where('category_id', $category->id)->findOrFail($data['match_a']);
        $b = \App\Models\GameMatch::where('category_id', $category->id)->findOrFail($data['match_b']);

        // Byes are stored as confirmed walkovers, but they aren't really played —
        // the manager must be able to move them. So block only GENUINELY played
        // matches (a real result, or a non-bye walkover such as a forfeit); a bye
        // walkover is movable and re-resolved after the swap.
        foreach ([$a, $b] as $m) {
            $played = $m->state === \App\Enums\MatchState::Confirmed
                && ! ($m->result_type?->value === 'walkover' && $m->incident_note === 'Bye');
            abort_if($played, 422, 'No se puede mover un partido ya jugado.');
        }

        // Both chosen sides must hold a real occupant (a pair or a seed label) —
        // you can't swap into an empty "Por definir" bye side, which would leave a
        // slot with nobody in it.
        $occupied = fn(\App\Models\GameMatch $m, string $s) => $s === 'a'
            ? ($m->pair_a_id || $m->seed_label_a)
            : ($m->pair_b_id || $m->seed_label_b);
        abort_unless($occupied($a, $data['side_a']) && $occupied($b, $data['side_b']),
            422, 'Selecciona dos posiciones ocupadas para intercambiar (no un hueco de bye).');

        // Snapshot before, for the audit trail.
        $beforeA = ['seed_label_a' => $a->seed_label_a, 'seed_label_b' => $a->seed_label_b, 'pair_a_id' => $a->pair_a_id, 'pair_b_id' => $a->pair_b_id];
        $beforeB = ['seed_label_a' => $b->seed_label_a, 'seed_label_b' => $b->seed_label_b, 'pair_a_id' => $b->pair_a_id, 'pair_b_id' => $b->pair_b_id];

        // Swap + re-resolve any touched bye (re-point walkover + round-2 feed)
        // atomically, so the bracket is never left half-updated.
        \Illuminate\Support\Facades\DB::transaction(function () use ($a, $b, $data) {
            $this->brackets->swapSlots($a, $data['side_a'], $b, $data['side_b']);
            $this->brackets->resolveByeAfterEdit($a);
            if ($b->id !== $a->id) {
                $this->brackets->resolveByeAfterEdit($b);
            }
        });

        // Audit both affected matches (manual position edit — kept even post-lock).
        $a->refresh();
        $b->refresh();
        foreach ([[$a, $beforeA], [$b, $beforeB]] as [$m, $before]) {
            \App\Models\MatchAudit::create([
                'game_match_id' => $m->id,
                'user_id' => $request->user()->id,
                'action' => 'bracket_position_edit',
                'before' => $before,
                'after' => ['seed_label_a' => $m->seed_label_a, 'seed_label_b' => $m->seed_label_b, 'pair_a_id' => $m->pair_a_id, 'pair_b_id' => $m->pair_b_id],
                'note' => $tournament->isLocked() ? 'Edición manual de posiciones (torneo bloqueado)' : 'Edición manual de posiciones',
            ]);
        }

        return back()->with('status', 'Posiciones intercambiadas.');
    }

    /** Show the bracket. */
    /**
     * One-page bracket PDF for a single category. Page size fits the bracket (no
     * letterboxing). ?layout=linear|mirror; omitted → auto (mirror for 9+ first-
     * round matches, i.e. a 32+ draw, else linear).
     */
    public function bracketPdf(
        Request $request,
        Tournament $tournament,
        Category $category,
        \App\Services\Tournament\BracketPdfComposer $composer,
        \App\Services\Tournament\GhostQualifierResolver $ghost,
    ) {
        $this->authorize('view', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        $matches = \App\Models\GameMatch::where('category_id', $category->id)
            ->whereNull('group_id')
            ->with(['pairA.player1', 'pairA.player2', 'pairB.player1', 'pairB.player2', 'feederA', 'feederB'])
            ->orderBy('round')->orderBy('slot')->orderBy('id')
            ->get();
        abort_if($matches->isEmpty(), 404, 'Esta categoría no tiene llave de eliminación.');

        $firstRound = $matches->where('round', 1)->whereNull('group_id')->count();
        $layout = $request->get('layout');
        if (! in_array($layout, ['linear', 'mirror'], true)) {
            $layout = $firstRound > 8 ? 'mirror' : 'linear';
        }

        $data = $composer->compose($matches, $layout);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('dashboard.schedule.pdf-bracket', [
            'tournament' => $tournament,
            'category' => $category,
            'categoryUrl' => route('public.category', [$tournament, $category]),
            'matches' => $matches,
            'ghost' => $ghost->mapFor($category),
            'layoutData' => $data,
            'generatedAt' => now('America/Mexico_City'),
        ])->setPaper([0, 0, $data['width'], $data['height']]);

        return $pdf->download(\Illuminate\Support\Str::slug($tournament->name . ' ' . $category->name) . '-llave.pdf');
    }

    public function bracket(Tournament $tournament, Category $category)
    {
        $this->authorize('view', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        $matches = $category->matches()
            ->whereNull('group_id')
            ->with('pairA.player1', 'pairA.player2', 'pairB.player1', 'pairB.player2')
            ->orderBy('round')->orderBy('slot')
            ->get()
            ->groupBy('round');

        $resolver = app(\App\Services\Tournament\GhostQualifierResolver::class);
        $groupTags = $resolver->groupTagsFor($category);
        // Ghost qualifiers: [ seedLabel => pairName ] for slots whose source group
        // has finished but whose pair isn't bound yet. Lets managers preview who
        // would fill each llave slot. (Same map the public bracket uses.)
        $ghostQualifiers = $resolver->mapFor($category);
        $separation = $this->separationView($category);
        return view('dashboard.brackets.index', compact('tournament', 'category', 'matches', 'groupTags', 'ghostQualifiers', 'separation'));
    }

    /**
     * Build the "llave ajustada" comparison for the bracket page: the original
     * (pre-correction) round-1 pairings vs the corrected ones, with same-group
     * collisions flagged. Returns null when no auto-correction was applied.
     */
    private function separationView(Category $category): ?array
    {
        $sep = $category->bracket_separation;
        if (! $sep || empty($sep['moves'])) {
            return null;
        }

        // pair id => [name, group letter]
        $info = [];
        $groups = $category->groups()->orderBy('position')->orderBy('id')
            ->with('pairs.player1', 'pairs.player2')->get();
        foreach ($groups as $i => $group) {
            $letter = \App\Support\GroupLetter::at($i);
            foreach ($group->pairs as $pair) {
                $info[$pair->id] = ['name' => $pair->name(), 'group' => $letter];
            }
        }
        $name = fn($id) => $id ? ($info[$id]['name'] ?? '¿?') : 'BYE';
        $grp = fn($id) => $id ? ($info[$id]['group'] ?? null) : null;

        $orig = $sep['original'] ?? [];
        $corr = $sep['corrected'] ?? [];
        ksort($orig);

        $rows = [];
        foreach ($orig as $slot => $pairIds) {
            [$oa, $ob] = $pairIds;
            [$ca, $cb] = $corr[$slot] ?? [$oa, $ob];
            $rows[] = [
                'slot' => (int) $slot,
                'orig' => ['a' => $name($oa), 'b' => $name($ob), 'ga' => $grp($oa), 'gb' => $grp($ob),
                    'collision' => $oa && $ob && $grp($oa) !== null && $grp($oa) === $grp($ob)],
                'corr' => ['a' => $name($ca), 'b' => $name($cb), 'ga' => $grp($ca), 'gb' => $grp($cb)],
            ];
        }

        return [
            'fixed' => (int) ($sep['fixed'] ?? 0),
            'residual' => (int) (($sep['r1_residual'] ?? 0) + ($sep['r2_residual'] ?? 0)),
            'moves' => (int) $sep['moves'],
            'rows' => $rows,
        ];
    }

    /**
     * Merge the manager's tie resolution into the qualifier list: auto
     * qualifiers + the manager-chosen extras (in the order they picked).
     */
    private function mergeResolvedTie(array $result, array $chosen): array
    {
        // qualifiers already contains the auto qualifiers; tie['pairs'] were the
        // contested ones. Recompute auto (non-tied) then append chosen.
        $tiePairs = $result['tie']['pairs'];
        $auto = array_values(array_filter(
            $result['qualifiers'],
            fn($id) => ! in_array($id, $tiePairs, true)
        ));
        return array_merge($auto, $chosen);
    }
    /** Live bracket-shape preview for the current config (JSON). */
    public function bracketPreview(Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        return response()->json($this->brackets->bracketPreview($category));
    }

    /**
     * Save per-group winner overrides. Body: winners[<groupPosition>] = <n>.
     * A value equal to the global advance_per_group is dropped (kept sparse),
     * so the map only stores true overrides. Empty map → null (all global).
     */
    public function savePerGroupWinners(Request $request, Tournament $tournament, Category $category)
    {
        $this->authorize('update', $category);
        abort_unless($category->tournament_id === $tournament->id, 404);

        $data = $request->validate([
            'winners' => ['nullable', 'array'],
            'winners.*' => ['nullable', 'integer', 'min:1', 'max:8'],
        ]);

        $global = (int) $category->advance_per_group;
        $map = [];
        foreach (($data['winners'] ?? []) as $pos => $n) {
            $n = (int) $n;
            if ($n >= 1 && $n !== $global) {
                $map[(string) (int) $pos] = $n; // keep only real overrides
            }
        }

        $category->winners_per_group = empty($map) ? null : $map;
        $category->save();

        // Return the fresh preview so the UI can update in one round-trip.
        return response()->json([
            'ok' => true,
            'preview' => $this->brackets->bracketPreview($category->fresh()),
        ]);
    }
}
