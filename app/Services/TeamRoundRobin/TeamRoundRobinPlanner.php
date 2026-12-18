<?php

namespace App\Services\TeamRoundRobin;

/**
 * Team round-robin fixture planner (per category).
 *
 * Competitors are FIXED pairs grouped into T teams; each team fields P pairs in
 * the category, and every pair plays exactly M matches. The planner validates
 * (T,P,M), lists the allowed M, generates a balanced fixture set, and verifies
 * every post-condition before anything is persisted.
 *
 * Framework-free on purpose: no Laravel/DB dependencies, so it is unit-runnable
 * from the CLI (see verify/verify_team_round_robin.php). It works on ABSTRACT
 * indices — a "pair" is [teamIndex, slotIndex], 0-based. Phase 4 maps those
 * indices onto real teams and their category pairs.
 *
 * Generation strategy (Option A, locked 2026-12-16):
 *   - shift decomposition when (T-1) | M            → deterministic, instant
 *   - complement trick for the dense half (M*2>full) → build the sparse side
 *   - seeded randomized greedy for the hard middle   → covers the realistic
 *     range (T<=7, any P<=6) 100%; the verifier is a hard gate so an invalid
 *     set is never returned.
 */
class TeamRoundRobinPlanner
{
    /** Greedy restart budget. Realistic sizes solve in a handful of restarts. */
    public int $restarts = 20000;

    /** Soft warning threshold on team count (generation stays reliable at/below). */
    public int $softTeamWarnAbove = 7;

    private function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }
        return $a;
    }

    /**
     * Allowed values of M for a given T and P: positive multiples of
     * (T-1)/gcd(P, T-1), up to P*(T-1).
     *
     * @return int[]
     */
    public function allowedMatchesPerPair(int $T, int $P): array
    {
        if ($T < 2 || $P < 1) {
            return [];
        }
        $step = intdiv($T - 1, $this->gcd($P, $T - 1));
        $hi = $P * ($T - 1);
        $out = [];
        for ($m = $step; $m <= $hi; $m += $step) {
            $out[] = $m;
        }
        return $out;
    }

    /**
     * Validate (T,P,M). Returns [valid, reason (Spanish, null if ok),
     * allowed (int[] of valid M for this T,P)].
     *
     * @return array{valid: bool, reason: ?string, allowed: int[]}
     */
    public function validate(int $T, int $P, int $M): array
    {
        $allowed = $this->allowedMatchesPerPair($T, $P);

        if ($T < 2) {
            return ['valid' => false, 'reason' => 'Se requieren al menos 2 equipos (T ≥ 2).', 'allowed' => $allowed];
        }
        if ($P < 1) {
            return ['valid' => false, 'reason' => 'Se requiere al menos 1 pareja por equipo (P ≥ 1).', 'allowed' => $allowed];
        }
        if ($M < 1) {
            return ['valid' => false, 'reason' => 'Cada pareja debe jugar al menos 1 partido (M ≥ 1).', 'allowed' => $allowed];
        }
        if ($M > $P * ($T - 1)) {
            return [
                'valid' => false,
                'reason' => "Cada pareja tiene solo " . ($P * ($T - 1)) . " oponentes distintos; M no puede ser mayor. Valores permitidos de M: " . implode(', ', $allowed) . '.',
                'allowed' => $allowed,
            ];
        }
        if (($P * $M) % ($T - 1) !== 0) {
            return [
                'valid' => false,
                'reason' => "Los " . ($P * $M) . " partidos de cada equipo no se reparten en partes iguales entre los " . ($T - 1) . " rivales. Valores permitidos de M: " . implode(', ', $allowed) . '.',
                'allowed' => $allowed,
            ];
        }

        return ['valid' => true, 'reason' => null, 'allowed' => $allowed];
    }

    /** Matches per team-vs-team meeting, K = (P*M)/(T-1). */
    public function matchesPerTeamMeeting(int $T, int $P, int $M): int
    {
        return intdiv($P * $M, $T - 1);
    }

    /** Total matches, (T*P*M)/2. */
    public function totalMatches(int $T, int $P, int $M): int
    {
        return intdiv($T * $P * $M, 2);
    }

    /**
     * Generate a fixture set. Each match is [[teamA, slotA], [teamB, slotB]],
     * 0-based, teamA < teamB. Returns null if a valid set could not be built
     * (should not happen in the realistic range; caller must still verify()).
     *
     * @return array<int, array{0: array{0:int,1:int}, 1: array{0:int,1:int}}>|null
     */
    public function generate(int $T, int $P, int $M, int $seed = 1): ?array
    {
        $v = $this->validate($T, $P, $M);
        if (! $v['valid']) {
            return null;
        }

        $full = $P * ($T - 1);
        $useComplement = ($M * 2 > $full);
        $target = $useComplement ? $full - $M : $M;

        // Build a design for `target` (the sparser side when complementing).
        // target === 0 means the sparse side is the EMPTY design; its complement
        // (M = P*(T-1)) is the complete design, produced by complementDesign below.
        if ($target === 0) {
            $base = [];
        } elseif ($target % ($T - 1) === 0) {
            $base = $this->shiftDesign($T, $P, $target);
        } else {
            $base = $this->greedyDesign($T, $P, $target, $seed);
            if ($base === null) {
                return null;
            }
        }

        return $useComplement ? $this->complementDesign($T, $P, $base) : $base;
    }

    /** All unordered team pairs (A < B). @return array<int, array{0:int,1:int}> */
    private function teamMeetings(int $T): array
    {
        $out = [];
        for ($a = 0; $a < $T; $a++) {
            for ($b = $a + 1; $b < $T; $b++) {
                $out[] = [$a, $b];
            }
        }
        return $out;
    }

    /**
     * Deterministic design when (T-1) | M: each meeting uses d = M/(T-1)
     * cyclic-shift perfect matchings, giving exactly d matches per pair per
     * meeting and M per pair overall — perfectly balanced.
     */
    private function shiftDesign(int $T, int $P, int $M): array
    {
        $d = intdiv($M, $T - 1); // shifts per meeting (0..d-1); d <= P
        $out = [];
        foreach ($this->teamMeetings($T) as [$A, $B]) {
            for ($s = 0; $s < $d; $s++) {
                for ($i = 0; $i < $P; $i++) {
                    $j = ($i + $s) % $P;
                    $out[] = [[$A, $i], [$B, $j]];
                }
            }
        }
        return $out;
    }

    /**
     * Seeded randomized greedy with restarts. For each meeting pick K distinct
     * cross-team cells respecting per-pair budgets; restart on a dead end.
     */
    private function greedyDesign(int $T, int $P, int $M, int $seed): ?array
    {
        $K = $this->matchesPerTeamMeeting($T, $P, $M);
        $meetings = $this->teamMeetings($T);

        for ($attempt = 0; $attempt < $this->restarts; $attempt++) {
            mt_srand($seed + $attempt);

            $budget = [];
            for ($t = 0; $t < $T; $t++) {
                for ($i = 0; $i < $P; $i++) {
                    $budget[$t * $P + $i] = $M;
                }
            }

            $order = $meetings;
            $this->shuffle($order);

            $out = [];
            $ok = true;

            foreach ($order as [$A, $B]) {
                $cells = [];
                for ($i = 0; $i < $P; $i++) {
                    for ($j = 0; $j < $P; $j++) {
                        $cells[] = [$i, $j];
                    }
                }
                $this->shuffle($cells);

                $got = 0;
                foreach ($cells as [$i, $j]) {
                    if ($got === $K) {
                        break;
                    }
                    $ka = $A * $P + $i;
                    $kb = $B * $P + $j;
                    if ($budget[$ka] > 0 && $budget[$kb] > 0) {
                        $budget[$ka]--;
                        $budget[$kb]--;
                        $out[] = [[$A, $i], [$B, $j]];
                        $got++;
                    }
                }
                if ($got < $K) {
                    $ok = false;
                    break;
                }
            }

            if ($ok) {
                $allZero = true;
                foreach ($budget as $b) {
                    if ($b !== 0) {
                        $allZero = false;
                        break;
                    }
                }
                if ($allZero) {
                    return $out;
                }
            }
        }

        return null;
    }

    /** Per-meeting complement: all P*P cells minus those used in $base. */
    private function complementDesign(int $T, int $P, array $base): array
    {
        $used = [];
        foreach ($base as [$a, $b]) {
            $used[$this->cellId($a[0], $a[1], $b[0], $b[1])] = true;
        }

        $out = [];
        foreach ($this->teamMeetings($T) as [$A, $B]) {
            for ($i = 0; $i < $P; $i++) {
                for ($j = 0; $j < $P; $j++) {
                    if (! isset($used[$this->cellId($A, $i, $B, $j)])) {
                        $out[] = [[$A, $i], [$B, $j]];
                    }
                }
            }
        }
        return $out;
    }

    /** Fisher–Yates using the seeded mt_rand. */
    private function shuffle(array &$arr): void
    {
        for ($i = count($arr) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$arr[$i], $arr[$j]] = [$arr[$j], $arr[$i]];
        }
    }

    private function cellId(int $A, int $i, int $B, int $j): string
    {
        // Meetings always have A < B, so this id is canonical per matchup.
        return "$A:$i-$B:$j";
    }

    /**
     * Hard verifier — returns null if every post-condition holds, else a
     * Spanish reason. Callers MUST refuse to persist a non-null result.
     */
    public function verify(int $T, int $P, int $M, array $matches): ?string
    {
        $K = $this->matchesPerTeamMeeting($T, $P, $M);

        if (count($matches) !== $this->totalMatches($T, $P, $M)) {
            return 'Número total de partidos incorrecto.';
        }

        $perPair = [];
        $perMeeting = [];
        $seen = [];

        foreach ($matches as $m) {
            [$a, $b] = $m;
            if ($a[0] === $b[0]) {
                return 'Dos parejas de la misma escuadra fueron emparejadas.';
            }

            // Canonicalize endpoints so a duplicate in either order is caught.
            if ($a[0] > $b[0]) {
                [$a, $b] = [$b, $a];
            }
            $id = $this->cellId($a[0], $a[1], $b[0], $b[1]);
            if (isset($seen[$id])) {
                return 'Un enfrentamiento pareja-vs-pareja aparece más de una vez.';
            }
            $seen[$id] = true;

            $ka = $a[0] * $P + $a[1];
            $kb = $b[0] * $P + $b[1];
            $perPair[$ka] = ($perPair[$ka] ?? 0) + 1;
            $perPair[$kb] = ($perPair[$kb] ?? 0) + 1;

            $tk = $a[0] < $b[0] ? "{$a[0]}-{$b[0]}" : "{$b[0]}-{$a[0]}";
            $perMeeting[$tk] = ($perMeeting[$tk] ?? 0) + 1;
        }

        for ($t = 0; $t < $T; $t++) {
            for ($i = 0; $i < $P; $i++) {
                if (($perPair[$t * $P + $i] ?? 0) !== $M) {
                    return "La pareja (equipo $t, lugar $i) no juega exactamente M = $M partidos.";
                }
            }
        }

        foreach ($this->teamMeetings($T) as [$A, $B]) {
            if (($perMeeting["$A-$B"] ?? 0) !== $K) {
                return "Los equipos $A y $B no se enfrentan exactamente K = $K veces.";
            }
        }

        return null;
    }

    /**
     * Validate → generate → verify in one call. Structured result for the
     * controller (Phase 4). Never returns matches that fail verification.
     *
     * @return array{
     *   valid: bool, reason: ?string, allowed: int[],
     *   K: ?int, total: ?int, warning: ?string,
     *   matches: ?array, error: ?string
     * }
     */
    public function plan(int $T, int $P, int $M, int $seed = 1): array
    {
        $v = $this->validate($T, $P, $M);
        if (! $v['valid']) {
            return [
                'valid' => false, 'reason' => $v['reason'], 'allowed' => $v['allowed'],
                'K' => null, 'total' => null, 'warning' => null, 'matches' => null, 'error' => null,
            ];
        }

        $warning = $T > $this->softTeamWarnAbove
            ? "Con más de {$this->softTeamWarnAbove} equipos la generación puede tardar o fallar en configuraciones muy densas; revisa el resultado."
            : null;

        $matches = $this->generate($T, $P, $M, $seed);
        if ($matches === null) {
            return [
                'valid' => true, 'reason' => null, 'allowed' => $v['allowed'],
                'K' => $this->matchesPerTeamMeeting($T, $P, $M),
                'total' => $this->totalMatches($T, $P, $M),
                'warning' => $warning, 'matches' => null,
                'error' => 'No se pudo generar un rol válido para estos valores. Prueba otra M de la lista permitida.',
            ];
        }

        $err = $this->verify($T, $P, $M, $matches);
        if ($err !== null) {
            // Never hand back an unverified set.
            return [
                'valid' => true, 'reason' => null, 'allowed' => $v['allowed'],
                'K' => $this->matchesPerTeamMeeting($T, $P, $M),
                'total' => $this->totalMatches($T, $P, $M),
                'warning' => $warning, 'matches' => null,
                'error' => "La verificación del rol falló ($err). No se guardó nada.",
            ];
        }

        return [
            'valid' => true, 'reason' => null, 'allowed' => $v['allowed'],
            'K' => $this->matchesPerTeamMeeting($T, $P, $M),
            'total' => $this->totalMatches($T, $P, $M),
            'warning' => $warning, 'matches' => $matches, 'error' => null,
        ];
    }
}
