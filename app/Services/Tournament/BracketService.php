<?php

namespace App\Services\Tournament;

use App\Enums\CategoryFormat;
use App\Enums\MatchState;
use App\Models\Category;
use App\Models\GameMatch;
use App\Models\Group;
use App\Models\Pair;
use Illuminate\Support\Facades\DB;

/**
 * Bracket logic for elimination and hybrid (groups → knockout) categories.
 *
 * Qualification (hybrid):
 *   - top `advance_per_group` from each group auto-qualify
 *   - `extra_qualifiers` best finishers from the next place down, ranked ACROSS
 *     groups, fill the remaining slots
 *   - if a cross-group tie on the boundary can't be broken, we surface it for
 *     manual resolution rather than picking arbitrarily
 *
 * Bracket:
 *   - size = next power of 2 ≥ qualifiers; top seeds get byes
 *   - standard seeding pairs 1-vs-last, etc.
 *   - confirming a match auto-advances the winner into its parent feeder slot
 */
class BracketService
{
    use \App\Services\Tournament\Concerns\RanksCrossGroupQualifiers;

    public function __construct(private StandingsService $standings) {}

    /**
     * Public cross-group ranking of arbitrary standing rows, using the same logic
     * the qualifier binder uses. Lets the public "general" leaderboard order its
     * rows by the tournament's configured tiebreak criteria, in lockstep with how
     * qualifiers are chosen. Pass the sanitized tiebreak order (null = legacy).
     *
     * @param  Collection<int,array>  $rows
     * @return array<int,array>
     */
    public function rankRowsCrossGroup(\Illuminate\Support\Collection $rows, ?array $order = null): array
    {
        return $this->rankCrossGroup($rows, $order);
    }

    /**
     * Reorder a set of qualifier pair ids by the category's OVERALL cross-group
     * ranking (best finisher = seed 1), using the tournament's tiebreak order.
     * The SET is unchanged — only the seed order is. Any id not found in the
     * standings is appended in its original order as a safety net.
     *
     * @param  array<int,int>  $qualifierIds  ordered qualifier ids (group-seeded)
     * @return array<int,int>  reordered by overall rank
     */
    public function seedByOverall(Category $category, array $qualifierIds): array
    {
        if (count($qualifierIds) < 2) {
            return $qualifierIds;
        }

        $wanted = array_flip(array_map('intval', $qualifierIds));

        $rows = [];
        foreach ($category->groups()->with('pairs')->get() as $group) {
            foreach ($this->standings->forGroup($group) as $r) {
                if (isset($wanted[(int) $r['pair_id']])) {
                    $rows[] = $r;
                }
            }
        }

        $order = \App\Support\TiebreakCriteria::sanitize($category->tournament->tiebreak_order ?? null);
        $rankedIds = array_map(
            fn($r) => (int) $r['pair_id'],
            $this->rankCrossGroup(collect($rows), $order)
        );

        foreach ($qualifierIds as $id) {
            if (! in_array((int) $id, $rankedIds, true)) {
                $rankedIds[] = (int) $id;
            }
        }

        return $rankedIds;
    }

    // --- Qualification (hybrid) ---------------------------------------

    /**
     * Determine the qualifiers for a hybrid category.
     *
     * @return array{
     *   qualifiers: array<int, int>,   // ordered pair ids (seeds)
     *   tie: null|array,               // unresolved boundary tie, if any
     * }
     */
    public function qualifiers(Category $category, bool $breakTies = false): array
    {
        $groups = $category->groups()->with('pairs')->orderBy('position')->get();
        $auto = [];
        $pool = []; // boundary finishers competing for extra slots

        foreach ($groups->values() as $gi => $group) {
            $standing = $this->standings->forGroup($group);
            // Per-group override when set, else the global advance_per_group.
            $n = method_exists($category, 'winnersForGroupPosition')
                ? $category->winnersForGroupPosition($gi)
                : (int) $category->advance_per_group;

            // Auto qualifiers: top N.
            foreach ($standing->take($n) as $row) {
                $auto[] = $row['pair_id'];
            }
            // Boundary finisher: the (N+1)-th place → extra-qualifier pool.
            if ($category->extra_qualifiers > 0 && $standing->count() > $n) {
                $pool[] = $standing->get($n);
            }
        }

        $extras = [];
        $tie = null;

        if ($category->extra_qualifiers > 0 && ! empty($pool)) {
            $order = \App\Support\TiebreakCriteria::sanitize($category->tournament->tiebreak_order ?? null);
            $rankedPool = $this->rankCrossGroup(collect($pool), $order);
            $need = $category->extra_qualifiers;

            // Detect an unbreakable tie on the boundary (more tied than slots).
            $tie = $this->boundaryTie($rankedPool, $need);

            // Normally an unbreakable boundary tie returns NO extras so the manager
            // resolves it (the positional generate flow prompts). With $breakTies —
            // the live auto-fill — we STILL fill the extras deterministically by the
            // tiebreak order (what the live projection already shows) and report the
            // tie so the caller can notify. This is why overall-seeded extras now
            // bind on their own instead of staying ghosted.
            if (! $tie || $breakTies) {
                $extras = collect($rankedPool)->take($need)->pluck('pair_id')->all();
            }
        }

        return [
            'qualifiers' => array_merge($auto, $extras),
            'tie' => $tie,
        ];
    }

    /**
     * If the pairs straddling the cut (positions `need-1` and `need`) are tied
     * on every automatic criterion, return the tied set for manual resolution.
     */
    private function boundaryTie(array $ranked, int $need): ?array
    {
        if ($need <= 0 || $need >= count($ranked)) return null;

        $last = $ranked[$need - 1];   // last auto-in
        $first = $ranked[$need];      // first out

        if (! $this->crossGroupRowsTied($last, $first)) {
            return null;
        }

        // Collect everyone tied with the boundary on the automatic criteria.
        $tiedRows = array_values(array_filter($ranked, fn($r) => $this->crossGroupRowsTied($r, $last)));

        return [
            'pairs' => collect($tiedRows)->pluck('pair_id')->all(),
            'slots' => $need - $this->countStrictlyAbove($ranked, $last),
            'rows' => $tiedRows,
        ];
    }

    private function countStrictlyAbove(array $ranked, array $ref): int
    {
        return count(array_filter($ranked, fn($r) => ! $this->crossGroupRowsTied($r, $ref)
            && ($r['points'] > $ref['points']
                || ($r['points'] === $ref['points'] && $r['set_diff'] > $ref['set_diff'])
                || ($r['points'] === $ref['points'] && $r['set_diff'] === $ref['set_diff'] && $r['game_diff'] > $ref['game_diff']))));
    }



    // --- Bracket construction -----------------------------------------

    /**
     * Build the elimination bracket from an ordered list of qualifier pair ids
     * (index 0 = top seed). Persists matches with feeder links. Wipes existing
     * bracket matches first (pre-lock only).
     */
    public function build(Category $category, array $seedPairIds): void
    {
        $count = count($seedPairIds);
        if ($count < 2) {
            throw new \RuntimeException('Se necesitan al menos 2 parejas para la llave.');
        }

        $size = $this->nextPowerOfTwo($count);
        $seedOrder = $this->seedPositions($size); // 1-indexed seed at each slot

        DB::transaction(function () use ($category, $seedPairIds, $size, $seedOrder) {
            // Clear existing bracket (group_id null = bracket matches) and reset
            // the separation gate so a rebuild re-corrects from scratch.
            GameMatch::where('category_id', $category->id)
                ->whereNull('group_id')->delete();
            $category->forceFill(['bracket_separation' => null])->save();

            $rounds = (int) log($size, 2);

            // Build round 1 with byes: a seeded pair vs the slot's opponent.
            // seedOrder gives the seed number (1..size) occupying each position.
            // Bye auto-advance is deferred until AFTER group-separation may have
            // rearranged occupants.
            $firstRound = [];
            for ($slot = 0; $slot < $size / 2; $slot++) {
                $seedTop = $seedOrder[$slot * 2] - 1;       // 0-indexed seed
                $seedBot = $seedOrder[$slot * 2 + 1] - 1;

                $pairTop = $seedPairIds[$seedTop] ?? null;  // null = bye
                $pairBot = $seedPairIds[$seedBot] ?? null;

                $firstRound[] = GameMatch::create([
                    'category_id' => $category->id,
                    'round' => 1,
                    'slot' => $slot,
                    'pair_a_id' => $pairTop,
                    'pair_b_id' => $pairBot,
                ]);
            }

            // Build subsequent rounds, linking feeders.
            $prev = $firstRound;
            for ($round = 2; $round <= $rounds; $round++) {
                $current = [];
                for ($slot = 0; $slot < count($prev) / 2; $slot++) {
                    $fa = $prev[$slot * 2];
                    $fb = $prev[$slot * 2 + 1];

                    $current[] = GameMatch::create([
                        'category_id' => $category->id,
                        'round' => $round,
                        'slot' => $slot,
                        'feeder_a_id' => $fa->id,
                        'feeder_b_id' => $fb->id,
                    ]);
                }
                $prev = $current;
            }

            // Group-separation (pairs are known here, so it runs once right away),
            // then resolve byes and advance.
            if ($category->groups()->exists()) {
                $this->applyGroupSeparation($category, collect($firstRound));
            }

            $rows = GameMatch::where('category_id', $category->id)
                ->whereNull('group_id')->where('round', 1)->orderBy('slot')->get();

            foreach ($rows as $m) {
                if ($m->pair_a_id && ! $m->pair_b_id) {
                    $this->autoWin($m->fresh(), $m->pair_a_id);
                } elseif ($m->pair_b_id && ! $m->pair_a_id) {
                    $this->autoWin($m->fresh(), $m->pair_b_id);
                }
            }

            foreach ($rows as $m) {
                $fresh = $m->fresh();
                if ($fresh->winner_pair_id) {
                    $this->advanceWinner($fresh);
                }
            }

            // Optional third-place match (between the two semi-final losers) is
            // created lazily when semis confirm (handled in advanceWinner).
        });
    }

    // --- Positional bracket (labels before standings are final) -------

    /**
     * Build a bracket using POSITIONAL seed labels (A1, B2, …) for a hybrid
     * category, WITHOUT requiring final standings. The first round pairs each
     * group winner against a different group's runner-up (classic cross rule);
     * pairs bind later via bindQualifiers() once groups complete.
     *
     * Supports the common configs (advance 1 or 2 per group). Returns the count
     * of first-round matches built.
     */
    public function buildPositional(Category $category): void
    {
        // Overall-seeded categories use rank labels (O1..ON → "1º, 2º…") instead
        // of group-position labels (A1/B2). Delegating here means every caller of
        // buildPositional (manual generate, import, structure regen) builds the
        // right kind of bracket for the category automatically.
        if ($category->usesOverallSeeding()) {
            $this->buildOverallPositional($category);
            return;
        }

        // Pure ELIMINATION (no group stage): there are no group positions to seed
        // from, so build a direct seeded bracket from the confirmed pool. Without
        // this, buildPositional would look for groups and throw — which is the
        // 500 seen when regenerating the llave of an elimination-only category.
        if (! $category->format->hasGroups()) {
            $seedIds = $category->poolPairs()->orderBy('seed')->pluck('id')->all();
            $this->build($category, $seedIds);
            return;
        }

        $groups = $category->groups()->orderBy('position')->orderBy('id')->get();
        $groupCount = $groups->count();
        $adv = (int) $category->advance_per_group;
        $extra = (int) ($category->extra_qualifiers ?? 0);

        if ($groupCount < 1 || $adv < 1) {
            throw new \RuntimeException('Configura los grupos y cuántos avanzan antes de generar la llave.');
        }

        $orderedGroups = $groups->values();
        $perGroup = [];
        foreach ($orderedGroups as $gi => $g) {
            $perGroup[$gi] = method_exists($category, 'winnersForGroupPosition')
                ? $category->winnersForGroupPosition($gi)
                : $adv;
        }
        $seedLabels = $this->positionalSeedLabels($groupCount, $adv, $extra, $perGroup);

        if (count($seedLabels) < 1) {
            throw new \RuntimeException('No hay suficientes posiciones para una llave.');
        }

        $this->buildFromSeedLabels($category, $seedLabels);
    }

    /**
     * Overall-seeded positional bracket: rank labels O1..ON in strength order
     * (O1 = projected best overall). Same structure as buildPositional, so the
     * schedule is fixed; the OCCUPANT of each rank is projected live
     * (GhostQualifierResolver) and bound at completion (seedLabelMap/overall).
     */
    public function buildOverallPositional(Category $category): void
    {
        $groups = $category->groups()->orderBy('position')->orderBy('id')->get();
        $groupCount = $groups->count();
        if ($groupCount < 1) {
            throw new \RuntimeException('Configura los grupos antes de generar la llave.');
        }

        $n = $category->autoQualifiersTotal($groupCount) + (int) ($category->extra_qualifiers ?? 0);
        if ($n < 1) {
            throw new \RuntimeException('No hay suficientes clasificados para una llave.');
        }

        $labels = [];
        for ($k = 1; $k <= $n; $k++) {
            $labels[] = 'O' . $k;
        }

        $this->buildFromSeedLabels($category, $labels);
    }

    /**
     * Build a labeled bracket (round 1 holds seed labels; later rounds feeders)
     * from an ordered strength list of seed labels. Standard seeding puts seed 1
     * vs seed N, 2 vs N-1, etc. Wipes existing bracket matches first.
     *
     * @param  array<int,string>  $seedLabels  strength order (strongest first)
     */
    private function buildFromSeedLabels(Category $category, array $seedLabels): void
    {
        $size = max(2, $this->nextPowerOfTwo(count($seedLabels)));
        $padded = array_pad($seedLabels, $size, 'BYE');

        // Place seeds into bracket-slot order using STANDARD tournament seeding,
        // then pair adjacent slots (seed 1 & 2 in opposite halves, etc.).
        $order = $this->standardSeedOrder($size);   // 1-based seed per slot
        $slots = array_map(fn($seedNo) => $padded[$seedNo - 1], $order);

        $pairings = [];
        for ($i = 0; $i < $size; $i += 2) {
            $pairings[] = [$slots[$i], $slots[$i + 1]];
        }

        $rounds = (int) log($size, 2); // size 2 → 1 round (the final)

        DB::transaction(function () use ($category, $pairings, $rounds) {
            GameMatch::where('category_id', $category->id)->whereNull('group_id')->delete();
            // Rebuilding the bracket resets the separation gate so the next bind
            // re-corrects from scratch.
            $category->forceFill(['bracket_separation' => null])->save();

            $firstRound = [];
            foreach ($pairings as $slot => [$labelA, $labelB]) {
                $firstRound[] = GameMatch::create([
                    'category_id' => $category->id,
                    'round' => 1,
                    'slot' => $slot,
                    'seed_label_a' => $labelA,
                    'seed_label_b' => $labelB,
                ]);
            }

            // Subsequent rounds with feeder links. (None for a size-2 bye-final.)
            $prev = $firstRound;
            for ($round = 2; $round <= $rounds; $round++) {
                $current = [];
                for ($slot = 0; $slot < count($prev) / 2; $slot++) {
                    $current[] = GameMatch::create([
                        'category_id' => $category->id,
                        'round' => $round,
                        'slot' => $slot,
                        'feeder_a_id' => $prev[$slot * 2]->id,
                        'feeder_b_id' => $prev[$slot * 2 + 1]->id,
                    ]);
                }
                $prev = $current;
            }
        });
    }

    /**
     * Ordered seed-label list in TRUE STRENGTH ORDER (strongest first):
     * all group winners (A1, B1, C1…), then all runners-up (A2, B2, C2…), then
     * all third-places, and finally extra-qualifier slots (Q1, Q2…).
     *
     * No rotation here — separation of same-group qualifiers is handled by
     * standardSeedOrder() when placing these into bracket slots, which is the
     * mathematically correct place for it. Emitting a clean strength order lets
     * standard seeding do its job (seed 1 vs 2 in opposite halves, and a group's
     * #1/#2 meeting only in the final).
     *
     * @return array<int,string>
     */
    private function positionalSeedLabels(int $groupCount, int $adv, int $extra, ?array $perGroup = null): array
    {
        $letters = [];
        for ($i = 0; $i < $groupCount; $i++) $letters[] = \App\Support\GroupLetter::at($i);

        // Winners each group contributes (override or global).
        $winners = [];
        $maxPlace = 0;
        for ($i = 0; $i < $groupCount; $i++) {
            $w = $perGroup[$i] ?? $adv;
            $winners[$i] = max(1, (int) $w);
            $maxPlace = max($maxPlace, $winners[$i]);
        }

        // Tier by placement (all 1st, then all 2nd, …). A group only contributes
        // a place if it advances that many — so a group advancing 1 emits only
        // its A1, while a group advancing 2 also emits its X2.
        $seeds = [];
        for ($place = 1; $place <= $maxPlace; $place++) {
            for ($i = 0; $i < $groupCount; $i++) {
                if ($winners[$i] >= $place) {
                    $seeds[] = $letters[$i] . $place;
                }
            }
        }
        for ($k = 1; $k <= $extra; $k++) {
            $seeds[] = 'Q' . $k;
        }

        return $seeds;
    }

    /**
     * Standard single-elimination seed order for a bracket of $size (a power of
     * two). Returns the 1-based seed number that occupies each slot, top to
     * bottom, such that pairing adjacent slots gives the classic bracket:
     *   size 2 → [1, 2]
     *   size 4 → [1, 4, 2, 3]        pairs (1v4)(2v3)
     *   size 8 → [1, 8, 4, 5, 2, 7, 3, 6]
     *
     * Built recursively: each seed s at level n/2 expands to [s, (n+1 - s)] at
     * level n, which is the standard "fold the bracket" construction. This is
     * what puts seed 1 and seed 2 in opposite halves, 3 and 4 in opposite
     * quarters, and so on.
     *
     * @return array<int,int>  slotIndex => seedNumber (1-based)
     */
    private function standardSeedOrder(int $size): array
    {
        $order = [1, 2];
        while (count($order) < $size) {
            $n = count($order) * 2;      // next level size
            $next = [];
            foreach ($order as $s) {
                $next[] = $s;
                $next[] = $n + 1 - $s;
            }
            $order = $next;
        }
        return $order;
    }

    /**
     * Bind real qualifier pairs into a positional bracket once standings are
     * final. Resolves each seed label (e.g. "B2") to the pair that finished in
     * that group position, fills round-1 pairs, applies byes, and advances.
     */
    public function bindQualifiers(Category $category): array
    {
        // Map seed label → pair id from final standings. breakTies: the live
        // auto-fill always fills the extra slots (deterministically), reporting a
        // boundary tie if one had to be broken, rather than leaving them empty.
        $seed = $this->seedLabelMap($category, breakTies: true);
        $map = $seed['map'];

        $separation = null;

        DB::transaction(function () use ($category, $map, &$separation) {
            $firstRound = GameMatch::where('category_id', $category->id)
                ->whereNull('group_id')->where('round', 1)->orderBy('slot')->get();

            // 1) Naive bind: each slot label → the pair that finished there.
            foreach ($firstRound as $m) {
                $pairA = $m->seed_label_a ? ($map[$m->seed_label_a] ?? null) : null;
                $pairB = $m->seed_label_b ? ($map[$m->seed_label_b] ?? null) : null;
                $m->update(['pair_a_id' => $pairA, 'pair_b_id' => $pairB]);
            }

            // 2) Group-separation: ONCE, the first time the bracket binds at
            //    completion. Rearranges occupants so no two pairs from the same
            //    group meet before round 3. Skipped on later re-binds so manual
            //    "editar posiciones" overrides are preserved.
            if ($category->bracket_separation === null) {
                $separation = $this->applyGroupSeparation($category, $firstRound);
            }

            // 3) Byes + advance, on the (possibly rearranged) round-1 slots.
            $rows = GameMatch::where('category_id', $category->id)
                ->whereNull('group_id')->where('round', 1)->orderBy('slot')->get();

            foreach ($rows as $m) {
                if ($m->pair_a_id && ! $m->pair_b_id && $m->seed_label_b === 'BYE') {
                    $this->autoWin($m->fresh(), $m->pair_a_id);
                } elseif ($m->pair_b_id && ! $m->pair_a_id && $m->seed_label_a === 'BYE') {
                    $this->autoWin($m->fresh(), $m->pair_b_id);
                }
            }

            foreach ($rows as $m) {
                $fresh = $m->fresh();
                if ($fresh->winner_pair_id) $this->advanceWinner($fresh);
            }
        });

        return ['tie_broken' => $seed['tie'] !== null, 'tie' => $seed['tie'], 'separation' => $separation];
    }

    /**
     * Rearrange the just-bound round-1 occupants so two pairs from the same group
     * can't meet before round 3 (clean round 1 AND 2), staying as close to the
     * merit seeding as possible. Writes the corrected (label + pair, moved
     * together like a manual swap) into each slot and records a report on the
     * category — original pairing, counts, residual — so the manager can compare
     * both brackets. Applies to group-positional AND overall seeding (it keys off
     * each resolved pair's real group). Returns the report, or null when there's
     * nothing to separate.
     *
     * @param  \Illuminate\Support\Collection<int,GameMatch>  $firstRound  ordered by slot, pairs already bound
     */
    private function applyGroupSeparation(Category $category, $firstRound): ?array
    {
        $size = $firstRound->count() * 2;
        if ($size < 4) {
            return null; // a 2-slot final can't collide on its own group
        }

        $pairGroup = $this->pairGroupMap($category);

        // Capture the naive arrangement by bracket position (slot j → 2j / 2j+1).
        $labelAt = [];
        $pairAt = [];
        $groupByPos = [];
        $original = [];
        foreach ($firstRound as $m) {
            $j = (int) $m->slot;
            $pa = 2 * $j;
            $pb = 2 * $j + 1;
            $labelAt[$pa] = $m->seed_label_a;
            $pairAt[$pa] = $m->pair_a_id;
            $labelAt[$pb] = $m->seed_label_b;
            $pairAt[$pb] = $m->pair_b_id;
            $original[$j] = [$m->pair_a_id, $m->pair_b_id];

            if ($m->pair_a_id && $m->seed_label_a !== 'BYE') {
                $groupByPos[$pa] = $pairGroup[$m->pair_a_id] ?? ('p' . $m->pair_a_id);
            }
            if ($m->pair_b_id && $m->seed_label_b !== 'BYE') {
                $groupByPos[$pb] = $pairGroup[$m->pair_b_id] ?? ('p' . $m->pair_b_id);
            }
        }

        $res = (new GroupSeparationSeeder())->separate($size, $groupByPos);
        $fixed = ($res['r1_before'] + $res['r2_before']) - ($res['r1_after'] + $res['r2_after']);

        // Apply the corrected arrangement only when it actually moved occupants.
        $corrected = $original;
        if ($res['moves'] > 0) {
            $arr = $res['arrangement']; // finalPos => originalPos
            foreach ($firstRound as $m) {
                $j = (int) $m->slot;
                $pa = 2 * $j;
                $pb = 2 * $j + 1;
                $srcA = $arr[$pa] ?? $pa;
                $srcB = $arr[$pb] ?? $pb;
                // Label + pair travel together (like a manual swap). Labels may be
                // null on the direct-build path — keep them verbatim, don't coerce.
                $m->seed_label_a = $labelAt[$srcA] ?? null;
                $m->seed_label_b = $labelAt[$srcB] ?? null;
                $m->pair_a_id = $pairAt[$srcA] ?? null;
                $m->pair_b_id = $pairAt[$srcB] ?? null;
                $m->save();
                $corrected[$j] = [$m->pair_a_id, $m->pair_b_id];
            }
        }

        $report = [
            'checked_at' => now()->toIso8601String(),
            'moves' => $res['moves'],
            'fixed' => $fixed,
            'r1_before' => $res['r1_before'],
            'r2_before' => $res['r2_before'],
            'r1_residual' => $res['r1_after'],
            'r2_residual' => $res['r2_after'],
            'original' => $res['moves'] > 0 ? $original : null,
            'corrected' => $res['moves'] > 0 ? $corrected : null,
        ];

        $category->forceFill(['bracket_separation' => $report])->save();

        return $report;
    }

    /** pair id => group id, for every pair assigned to a group in this category. */
    private function pairGroupMap(Category $category): array
    {
        $map = [];
        foreach ($category->groups()->with('pairs')->get() as $group) {
            foreach ($group->pairs as $pair) {
                $map[$pair->id] = $group->id;
            }
        }
        return $map;
    }

    /**
     * label (A1, B2…, Q1… or O1..ON) → pair id, from final standings.
     * Returns ['map' => [...], 'tie' => ?array] — the tie is non-null when a
     * boundary tie among the extra qualifiers was auto-broken (for notifying).
     */
    private function seedLabelMap(Category $category, bool $breakTies = false): array
    {
        // Overall-seeded: O1..ON map to the qualifiers ranked by the overall
        // (cross-group) table, using the tournament's tiebreak order.
        if ($category->usesOverallSeeding()) {
            $q = $this->qualifiers($category, $breakTies);
            $ids = $this->seedByOverall($category, $q['qualifiers'] ?? []);
            $map = [];
            foreach ($ids as $k => $pairId) {
                $map['O' . ($k + 1)] = $pairId;
            }
            return ['map' => $map, 'tie' => $q['tie']];
        }

        $groups = $category->groups()->orderBy('position')->orderBy('id')->get();
        $letters = array_map(fn($i) => \App\Support\GroupLetter::at($i), array_keys($groups->all()));

        $map = [];
        // Track which (group, position) pairs are auto-qualifiers so the Q-slots
        // can be filled from the NEXT-best finishers without double-assigning.
        foreach ($groups as $i => $group) {
            $L = $letters[$i];
            $standing = $this->standings->forGroup($group);
            foreach ($standing as $pos => $row) {
                $map[$L . ($pos + 1)] = $row['pair_id']; // A1, A2…
            }
        }

        // Extra qualifiers (Q1, Q2…): the best boundary finishers ranked across
        // groups, as computed by qualifiers(). They come AFTER the auto pairs in
        // the returned list, so take the tail.
        $tie = null;
        $extra = (int) ($category->extra_qualifiers ?? 0);
        if ($extra > 0) {
            // Sum of per-group winners (honours winners_per_group overrides) —
            // qualifiers() lists all auto pairs first, then the extras.
            $q = $this->qualifiers($category, $breakTies);
            $tie = $q['tie'];
            $auto = $category->autoQualifiersTotal($groups->count());
            $ranked = $q['qualifiers'] ?? [];
            $extraIds = array_slice($ranked, $auto, $extra);
            foreach ($extraIds as $k => $pairId) {
                $map['Q' . ($k + 1)] = $pairId;
            }
        }

        return ['map' => $map, 'tie' => $tie];
    }

    /** True when every group in the category has all its matches confirmed. */
    public function groupsComplete(Category $category): bool
    {
        $pending = GameMatch::where('category_id', $category->id)
            ->whereNotNull('group_id')
            ->where('state', '!=', MatchState::Confirmed->value)
            ->exists();
        return ! $pending;
    }

    /** Swap the two seed labels (or pairs) between two round-1 bracket slots. */
    public function swapSlots(GameMatch $a, string $sideA, GameMatch $b, string $sideB): void
    {
        $labelCol = fn($s) => $s === 'a' ? 'seed_label_a' : 'seed_label_b';
        $pairCol = fn($s) => $s === 'a' ? 'pair_a_id' : 'pair_b_id';

        $tmpLabel = $a->{$labelCol($sideA)};
        $tmpPair = $a->{$pairCol($sideA)};

        $a->update([
            $labelCol($sideA) => $b->{$labelCol($sideB)},
            $pairCol($sideA) => $b->{$pairCol($sideB)},
        ]);
        $b->update([
            $labelCol($sideB) => $tmpLabel,
            $pairCol($sideB) => $tmpPair,
        ]);
    }

    /** Mark a bye/auto win without a score. */
    private function autoWin(GameMatch $match, int $pairId): void
    {
        $match->update([
            'state' => MatchState::Confirmed,
            'winner_pair_id' => $pairId,
            'result_type' => 'walkover',
            'incident_note' => 'Bye',
            'confirmed_at' => now(),
        ]);
    }

    /**
     * Push a confirmed match's winner into the correct slot of its parent.
     * Called after a result is confirmed (here and from the result flow in
     * Phase 6).
     */
    public function advanceWinner(GameMatch $match): void
    {
        if (! $match->winner_pair_id) return;

        $parent = GameMatch::where('feeder_a_id', $match->id)->first();
        $slot = 'pair_a_id';
        if (! $parent) {
            $parent = GameMatch::where('feeder_b_id', $match->id)->first();
            $slot = 'pair_b_id';
        }
        if (! $parent) return; // final has no parent

        $parent->update([$slot => $match->winner_pair_id]);

        // If both sides of the parent are byes/known winners and one is empty,
        // nothing else to do; the parent becomes playable when both filled.
    }

    /**
     * Inverse of advanceWinner: remove a feeder's winner from its parent slot.
     * Shallow by design — only called while editing positions (before any real
     * result exists downstream), so there is never a deeper cascade to undo.
     * Only clears the parent slot if it still holds THIS feeder's winner and the
     * parent itself hasn't been played.
     */
    public function retractWinner(GameMatch $match): void
    {
        if (! $match->winner_pair_id) return;

        $parent = GameMatch::where('feeder_a_id', $match->id)->first();
        $slot = 'pair_a_id';
        if (! $parent) {
            $parent = GameMatch::where('feeder_b_id', $match->id)->first();
            $slot = 'pair_b_id';
        }
        if (! $parent) return;

        if ((int) $parent->{$slot} === (int) $match->winner_pair_id
            && $parent->state !== MatchState::Confirmed) {
            $parent->update([$slot => null]);
        }
    }

    /**
     * Re-resolve a round-1 slot after a manual position edit (Editar posiciones).
     *
     * Byes are stored as confirmed walkovers, so moving one has to re-point the
     * walkover to the slot's CURRENT occupant and fix the round-2 propagation.
     * Because a swap only ever exchanges two OCCUPIED sides (controller guard), a
     * bye stays a bye and a real pairing stays a real pairing — only the occupant
     * changes, which keeps this to a re-point (no bracket reshape).
     *
     * Pure-elimination byes only (pair-id based). Hybrid positional slots (seed
     * labels, not yet bound) carry no winner and fall through untouched.
     */
    public function resolveByeAfterEdit(GameMatch $match): void
    {
        $match = $match->fresh();
        if ($match->group_id || (int) $match->round !== 1) return;

        $a = $match->pair_a_id;
        $b = $match->pair_b_id;
        $onePresent = (bool) $a !== (bool) $b; // exactly one side has a pair → bye

        if ($onePresent) {
            // Still a bye — point the walkover at whoever occupies it now.
            $present = (int) ($a ?: $b);
            if ((int) $match->winner_pair_id !== $present) {
                $this->retractWinner($match);          // pull the old winner out of round 2
                $this->autoWin($match, $present);       // re-confirm the bye for the new occupant
                $this->advanceWinner($match->fresh());  // push the new winner into round 2
            } elseif ($match->state !== MatchState::Confirmed) {
                $this->autoWin($match, $present);
                $this->advanceWinner($match->fresh());
            }
        } elseif ($a && $b) {
            // Became a real pairing — if it was a bye walkover, make it playable.
            if ($match->state === MatchState::Confirmed
                && $match->result_type?->value === 'walkover'
                && $match->incident_note === 'Bye') {
                $this->retractWinner($match);
                $match->update([
                    'state' => MatchState::Scheduled,
                    'winner_pair_id' => null,
                    'result_type' => 'normal',
                    'incident_note' => null,
                    'confirmed_at' => null,
                ]);
            }
        }
        // Both empty: a well-formed swap never produces this; leave as-is.
    }

    // --- Seeding helpers ----------------------------------------------

    private function nextPowerOfTwo(int $n): int
    {
        $p = 1;
        while ($p < $n) $p *= 2;
        return $p;
    }

    /**
     * Standard bracket seed positions for a bracket of given size.
     * Returns an array where index = slot position, value = seed number (1..size).
     * E.g. size 4 → [1,4,3,2] meaning slot0=seed1, slot1=seed4, etc.
     */
    private function seedPositions(int $size): array
    {
        $rounds = (int) log($size, 2);
        $seeds = [1, 2];
        for ($r = 1; $r < $rounds; $r++) {
            $next = [];
            $sum = count($seeds) * 2 + 1;
            foreach ($seeds as $s) {
                $next[] = $s;
                $next[] = $sum - $s;
            }
            $seeds = $next;
        }
        return $seeds;
    }
    /**
     * Preview the bracket shape for a category's CURRENT config, WITHOUT building.
     * Accounts for per-group winner overrides + extra_qualifiers, and caps each
     * group's winners at its pair count.
     *
     * @return array{
     *   qualifiers:int, size:int, byes:int, rounds:int,
     *   first_round:string, real_first_round_matches:int,
     *   per_group:array<int,array{group:string,winners:int,size:int}>,
     *   clean:bool, hint:?string
     * }
     */
    public function bracketPreview(Category $category): array
    {
        $groups = $category->groups()->withCount('pairs')->orderBy('position')->orderBy('id')->get();
        $groupCount = $groups->count();
        $extra = (int) ($category->extra_qualifiers ?? 0);

        $perGroup = [];
        $totalQ = 0;
        foreach ($groups->values() as $i => $group) {
            $want = method_exists($category, 'winnersForGroupPosition')
                ? $category->winnersForGroupPosition($i)
                : (int) $category->advance_per_group;
            $cap = max(0, (int) $group->pairs_count);
            $winners = $cap > 0 ? min($want, $cap) : $want;
            $totalQ += $winners;
            $perGroup[] = [
                'group' => $group->name,
                'winners' => $winners,
                'size' => (int) $group->pairs_count,
            ];
        }
        $totalQ += $extra;

        $size = $totalQ >= 1 ? max(2, $this->nextPowerOfTwo($totalQ)) : 0;
        $byes = max(0, $size - $totalQ);
        $rounds = $size >= 2 ? (int) log($size, 2) : 0;

        $roundName = match ($rounds) {
            1 => 'Final',
            2 => 'Semifinal',
            3 => 'Cuartos de final',
            4 => 'Octavos de final',
            5 => 'Dieciseisavos',
            default => $rounds > 0 ? ($rounds . ' rondas') : '—',
        };

        // R1 matches with two real pairs (byes never pair together under seeding).
        $firstRoundMatches = $size >= 2 ? intdiv($size, 2) : 0;
        $realFirstRoundMatches = max(0, $firstRoundMatches - $byes);

        // Same-group R1 collision check: with uneven per-group counts, standard
        // seeding can pair a group's #1 and #2 in round 1 (e.g. 5 qualifiers).
        // We detect it here so the preview can warn — a clean count avoids it.
        $sameGroupR1 = $this->previewSameGroupCollision($groups, $perGroup, $extra, $size);

        $clean = ($byes === 0) && empty($sameGroupR1);

        // Nudge toward a clean bracket when there are byes.
        $hint = null;
        if (! empty($sameGroupR1) && $groupCount > 0) {
            $pairsTxt = implode(', ', array_map(fn($p) => $p[0] . ' vs ' . $p[1], $sameGroupR1));
            $hint = "Con esta configuración, {$pairsTxt} podrían cruzarse en la 1ª ronda (mismo grupo). "
                . "Un número parejo de clasificados lo evita.";
        }
        if ($hint === null && $byes > 0 && $groupCount > 0) {
            // Would N winners/group (uniform) land cleanly?
            $suggestion = null;
            foreach ([1, 2, 3] as $u) {
                $q = $u * $groupCount + $extra;
                if ($q >= 2 && $this->nextPowerOfTwo($q) === $q) {
                    $suggestion = $u;
                    break;
                }
            }
            if ($suggestion !== null) {
                $hint = "Con {$suggestion} por grupo"
                    . ($extra ? " (+{$extra} extra)" : '')
                    . " serían " . ($suggestion * $groupCount + $extra) . " clasificados, llave exacta sin byes.";
            } else {
                $hint = "Hay {$byes} byes. Ajusta ganadores por grupo o los clasificados extra para una llave más pareja.";
            }
        }

        return [
            'qualifiers' => $totalQ,
            'size' => $size,
            'byes' => $byes,
            'rounds' => $rounds,
            'first_round' => $roundName,
            'real_first_round_matches' => $realFirstRoundMatches,
            'per_group' => $perGroup,
            'same_group_r1' => $sameGroupR1,
            'clean' => $clean,
            'hint' => $hint,
        ];
    }

    /**
     * Return same-group first-round collisions (["A1","A2"], …) for the current
     * config, by replaying the same label + seeding the builder uses. Empty when
     * the bracket separates all same-group qualifiers correctly.
     *
     * @param  \Illuminate\Support\Collection  $groups  position-ordered
     * @return array<int, array{0:string,1:string}>
     */
    private function previewSameGroupCollision($groups, array $perGroupRows, int $extra, int $size): array
    {
        if ($size < 2) return [];

        $groupCount = count($perGroupRows);
        $winners = array_map(fn($r) => (int) $r['winners'], $perGroupRows);

        // Build labels exactly like positionalSeedLabels().
        $letters = [];
        for ($i = 0; $i < $groupCount; $i++) $letters[] = \App\Support\GroupLetter::at($i);
        $maxPlace = $winners ? max($winners) : 0;
        $seeds = [];
        for ($place = 1; $place <= $maxPlace; $place++) {
            for ($i = 0; $i < $groupCount; $i++) {
                if (($winners[$i] ?? 0) >= $place) $seeds[] = $letters[$i] . $place;
            }
        }
        for ($k = 1; $k <= $extra; $k++) $seeds[] = 'Q' . $k;

        $padded = array_pad($seeds, $size, 'BYE');
        $order = $this->standardSeedOrder($size); // 1-based seed per slot
        $slots = array_map(fn($s) => $padded[$s - 1], $order);

        $collisions = [];
        for ($i = 0; $i < $size; $i += 2) {
            $a = $slots[$i];
            $b = $slots[$i + 1];
            if ($a === 'BYE' || $b === 'BYE') continue;
            // Same group iff first char matches and both are group seeds (letter+digit).
            if (isset($a[0], $b[0]) && $a[0] === $b[0] && ctype_alpha($a[0]) && $a[0] !== 'Q') {
                $collisions[] = [$a, $b];
            }
        }
        return $collisions;
    }
}
