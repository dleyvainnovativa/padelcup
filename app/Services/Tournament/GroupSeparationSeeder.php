<?php

namespace App\Services\Tournament;

/**
 * Reassigns qualifier pairs to bracket round-1 positions so two pairs from the
 * SAME group don't meet before round 3 — i.e. a clean round 1 AND round 2 —
 * while staying as close as possible to the merit seeding.
 *
 * Why this is needed: the bracket is built early with fixed seed LABELS and
 * standard tournament seeding separates group-mates only when the group is known
 * at build time (A1/B2…). The EXTRA qualifiers (Q1…/O#) resolve to a group only
 * once standings are final, so a slot like "C1 vs Q1" can land C1 against the
 * Group-C runner-up. This runs at bind time, when every seed's real group is
 * known, and repairs those collisions.
 *
 * Pure + deterministic: no framework, no randomness. Operates on bracket
 * positions (0..size-1); round-1 match j owns positions 2j and 2j+1; a block of
 * four consecutive positions resolves one round-2 winner, so two pairs in the
 * same block can meet by round 2.
 */
class GroupSeparationSeeder
{
    /**
     * @param  int  $size  bracket size (a power of two)
     * @param  array<int,mixed>  $groupByPos  position(0..size-1) => group key, NON-bye positions only
     * @return array{arrangement:array<int,int>, r1_before:int, r2_before:int, r1_after:int, r2_after:int, moves:int}
     *   arrangement maps finalPosition => originalPosition (which slot's occupant now sits here).
     */
    public function separate(int $size, array $groupByPos): array
    {
        $seedOrder = $this->standardSeedOrder($size); // position => seedNo (1-based)
        $positions = array_keys($groupByPos);

        // assignment: finalPos => originalPos, identity to start
        $assign = [];
        foreach ($positions as $p) {
            $assign[$p] = $p;
        }

        $before = $this->cost($size, $assign, $groupByPos, $seedOrder);
        $best = $before;

        // Greedy best-improving pairwise swaps until no swap lowers the
        // lexicographic cost (r1 collisions, then r2, then merit distortion).
        $guard = 0;
        do {
            $improved = false;
            $bestSwap = null;
            $bestCost = $best;
            $n = count($positions);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $pa = $positions[$i];
                    $pb = $positions[$j];
                    $trial = $assign;
                    [$trial[$pa], $trial[$pb]] = [$trial[$pb], $trial[$pa]];
                    $c = $this->cost($size, $trial, $groupByPos, $seedOrder);
                    if ($this->lt($c, $bestCost)) {
                        $bestCost = $c;
                        $bestSwap = [$pa, $pb];
                    }
                }
            }
            if ($bestSwap !== null) {
                [$pa, $pb] = $bestSwap;
                [$assign[$pa], $assign[$pb]] = [$assign[$pb], $assign[$pa]];
                $best = $bestCost;
                $improved = true;
            }
            $guard++;
        } while ($improved && $guard < 500);

        $moves = 0;
        foreach ($assign as $fp => $op) {
            if ($fp !== $op) {
                $moves++;
            }
        }

        return [
            'arrangement' => $assign,
            'r1_before' => $before[0],
            'r2_before' => $before[1],
            'r1_after' => $best[0],
            'r2_after' => $best[1],
            'moves' => $moves,
        ];
    }

    /** @return array{0:int,1:int,2:int} [r1 collisions, r2 collisions, merit distortion] */
    private function cost(int $size, array $assign, array $groupByPos, array $seedOrder): array
    {
        $g = function (int $pos) use ($assign, $groupByPos) {
            if (! array_key_exists($pos, $assign)) {
                return null;
            }
            return $groupByPos[$assign[$pos]] ?? null;
        };

        // Round 1: the two positions of a match hold the same group.
        $r1 = 0;
        for ($p = 0; $p < $size; $p += 2) {
            $ga = $g($p);
            $gb = $g($p + 1);
            if ($ga !== null && $gb !== null && $ga === $gb) {
                $r1++;
            }
        }

        // Round 2: within each block of four, a group appears in BOTH matches.
        $r2 = 0;
        for ($b = 0; $b < $size; $b += 4) {
            $m1 = [$g($b), $g($b + 1)];
            $m2 = [$g($b + 2), $g($b + 3)];
            foreach ($m1 as $x) {
                if ($x === null) {
                    continue;
                }
                foreach ($m2 as $y) {
                    if ($y !== null && $x === $y) {
                        $r2++;
                    }
                }
            }
        }

        // Distortion: how far occupants drifted from their merit seed, so the
        // repair prefers the smallest, fairest rearrangement.
        $dist = 0;
        foreach ($assign as $fp => $op) {
            $dist += abs($seedOrder[$op] - $seedOrder[$fp]);
        }

        return [$r1, $r2, $dist];
    }

    private function lt(array $a, array $b): bool
    {
        for ($i = 0; $i < 3; $i++) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] < $b[$i];
            }
        }
        return false;
    }

    /** position => seedNo (1-based) for a standard single-elim bracket. */
    private function standardSeedOrder(int $size): array
    {
        $order = [1, 2];
        while (count($order) < $size) {
            $n = count($order) * 2;
            $next = [];
            foreach ($order as $s) {
                $next[] = $s;
                $next[] = $n + 1 - $s;
            }
            $order = $next;
        }
        return $order;
    }
}
