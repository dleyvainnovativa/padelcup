<?php

namespace App\Services\TeamRoundRobin;

/**
 * Team "player" format planner (per category) — PLAYER-based.
 *
 * Supersedes the fixed-pair TeamRoundRobinPlanner. Competitors are PLAYERS, not
 * fixed pairs: each team fields J players in the category, the category has a
 * points SCHEDULE (a list of tiers, each tier = a point value + how many matches
 * each player plays at that tier), and the generator FORMS the pairs — a player
 * rotates partners across their matches. Each tier is an independent sub-design.
 *
 * Per-player targets (semantics A, locked 2026-12-22): in tier t a player plays
 * exactly `count_t` matches, UNLESS the player is not eligible for t (point 4),
 * in which case they play 0 there. So M (total per player) = sum of counts over
 * the tiers that player is eligible for.
 *
 * Framework-free on purpose: no Laravel/DB, CLI-runnable from
 * verify/verify_team_player_planner.php. Works on ABSTRACT indices — a player is
 * [teamIndex, slotIndex] 0-based; a match references two same-team slots per
 * side. A later phase maps indices onto real players/pairs.
 *
 * The three nested problems (all per tier t):
 *   1. within a team: a `count_t`-regular (multi)graph on its eligible players
 *      (distinct partners while count_t <= eligible-1; repeats only if forced).
 *   2. a no-self-loop multigraph on the T teams with degree d_team =
 *      eligible_t(team) * count_t / 2, spread as evenly as possible (balance).
 *   3. zip: each team-meeting consumes one unused pair from each side → a match.
 *
 * verify() is a HARD GATE — callers MUST refuse to persist a non-null reason.
 */
class TeamPlayerPlanner
{
    /** Greedy restart budget per sub-problem. Realistic sizes solve instantly. */
    public int $restarts = 4000;

    /** Soft warning threshold on team count. */
    public int $softTeamWarnAbove = 7;

    private int $seedBase = 1;

    private function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }
        return $a;
    }

    // ---------------------------------------------------------------------
    // Spec helpers
    //
    // spec = [
    //   'T'    => int,                      // teams (>= 2)
    //   'J'    => int,                      // players per team (slots 0..J-1)
    //   'tiers'=> [ ['points'=>int,'count'=>int], ... ],  // the category schedule
    //   'eligibility' => [team => [slot => int[] tierIdx]]  // optional; missing = all tiers
    // ]
    // ---------------------------------------------------------------------

    /** Player slots on $team eligible for tier $tierIdx (default: every slot). */
    public function eligibleSlots(array $spec, int $team, int $tierIdx): array
    {
        $out = [];
        $elig = $spec['eligibility'] ?? [];
        for ($s = 0; $s < $spec['J']; $s++) {
            $allowed = $elig[$team][$s] ?? null; // null => eligible for all tiers
            if ($allowed === null || in_array($tierIdx, $allowed, true)) {
                $out[] = $s;
            }
        }
        return $out;
    }

    /** Total matches a player (team,slot) should play across all eligible tiers. */
    public function matchesPerPlayer(array $spec, int $team, int $slot): int
    {
        $elig = $spec['eligibility'] ?? [];
        $allowed = $elig[$team][$slot] ?? null;
        $m = 0;
        foreach ($spec['tiers'] as $i => $tier) {
            if ($allowed === null || in_array($i, $allowed, true)) {
                $m += (int) $tier['count'];
            }
        }
        return $m;
    }

    /**
     * Counts c that yield a perfectly balanced tier for T teams and `elig`
     * eligible players per team (homogeneous): c*elig even AND (T-1) | (c*elig/2).
     * Used by the config UI to surface valid per-tier counts live.
     *
     * @return int[]  up to $max
     */
    public function allowedCounts(int $T, int $elig, int $max = 24): array
    {
        $out = [];
        if ($T < 2 || $elig < 2) {
            return $out;
        }
        for ($c = 1; $c <= $max; $c++) {
            $part = $c * $elig;              // participations per team in the tier
            if ($part % 2 !== 0) {
                continue;                     // can't pair within the team
            }
            if (intdiv($part, 2) % ($T - 1) !== 0) {
                continue;                     // can't split evenly across opponents
            }
            $out[] = $c;
        }
        return $out;
    }

    // ---------------------------------------------------------------------
    // Validation
    // ---------------------------------------------------------------------

    /**
     * Validate a spec. Returns [valid, reason (Spanish|null), tiers => per-tier
     * diagnostics]. Blocks on anything the generator could not satisfy.
     *
     * @return array{valid:bool, reason:?string, tiers:array}
     */
    public function validate(array $spec): array
    {
        $T = $spec['T'] ?? 0;
        $J = $spec['J'] ?? 0;
        $tiers = $spec['tiers'] ?? [];

        $diag = [];

        if ($T < 2) {
            return ['valid' => false, 'reason' => 'Se requieren al menos 2 equipos (T ≥ 2).', 'tiers' => $diag];
        }
        if ($J < 2) {
            return ['valid' => false, 'reason' => 'Se requieren al menos 2 jugadores por equipo (J ≥ 2).', 'tiers' => $diag];
        }
        if (count($tiers) === 0) {
            return ['valid' => false, 'reason' => 'La categoría no tiene ninguna entrada de puntos.', 'tiers' => $diag];
        }

        foreach ($tiers as $i => $tier) {
            $c = (int) ($tier['count'] ?? 0);
            $pts = (int) ($tier['points'] ?? 0);
            if ($c < 1) {
                return ['valid' => false, 'reason' => "La entrada de {$pts} pts no tiene partidos (count ≥ 1).", 'tiers' => $diag];
            }

            // Per-team eligible counts in this tier.
            $elig = [];
            for ($t = 0; $t < $T; $t++) {
                $elig[$t] = count($this->eligibleSlots($spec, $t, $i));
            }

            // 1. every team needs >= 2 eligible to field a pair.
            for ($t = 0; $t < $T; $t++) {
                if ($elig[$t] < 2) {
                    return [
                        'valid' => false,
                        'reason' => "Entrada de {$pts} pts: el equipo " . ($t + 1) . " tiene menos de 2 jugadores habilitados; no puede formar parejas.",
                        'tiers' => $diag,
                    ];
                }
            }

            // 2. within-team pairability: elig*c even for every team.
            $degree = [];
            for ($t = 0; $t < $T; $t++) {
                if (($elig[$t] * $c) % 2 !== 0) {
                    return [
                        'valid' => false,
                        'reason' => "Entrada de {$pts} pts: el equipo " . ($t + 1) . " tiene {$elig[$t]} jugadores habilitados × {$c} = número impar; no se pueden emparejar. Ajusta jugadores habilitados o la cantidad.",
                        'tiers' => $diag,
                    ];
                }
                $degree[$t] = intdiv($elig[$t] * $c, 2); // matches this team plays in the tier
            }

            // 3. team-meeting multigraph realizable: sum even, max <= sum of rest.
            $sum = array_sum($degree);
            if ($sum % 2 !== 0) {
                return [
                    'valid' => false,
                    'reason' => "Entrada de {$pts} pts: el total de partidos no es par; revisa jugadores habilitados.",
                    'tiers' => $diag,
                ];
            }
            $max = max($degree);
            if ($max > $sum - $max) {
                return [
                    'valid' => false,
                    'reason' => "Entrada de {$pts} pts: un equipo necesita más partidos que los demás juntos; no hay rival suficiente. Equilibra los jugadores habilitados.",
                    'tiers' => $diag,
                ];
            }

            // Homogeneous balance note (not a block when eligibility is uneven).
            $balanced = true;
            $homogeneous = count(array_unique($elig)) === 1;
            if ($homogeneous && $degree[0] % ($T - 1) !== 0) {
                $balanced = false;
            }

            $diag[$i] = [
                'points' => $pts,
                'count' => $c,
                'eligible_per_team' => $elig,
                'matches_per_team' => $degree,
                'total_matches' => intdiv($sum, 2),
                'homogeneous' => $homogeneous,
                'perfectly_balanced' => $homogeneous ? $balanced : null,
                'K_per_opponent' => ($homogeneous && $balanced) ? intdiv($degree[0], $T - 1) : null,
            ];
        }

        return ['valid' => true, 'reason' => null, 'tiers' => $diag];
    }

    /**
     * Total matches in the whole category (sum over tiers). Per tier, a team
     * plays `eligible*c/2` matches (each match uses 2 of its players); summing
     * those over teams double-counts each match (it has two teams), so the tier
     * total is that sum halved.
     */
    public function totalMatches(array $spec): int
    {
        $total = 0;
        foreach ($spec['tiers'] as $i => $tier) {
            $c = (int) $tier['count'];
            $degreeSum = 0;
            for ($t = 0; $t < $spec['T']; $t++) {
                $degreeSum += intdiv(count($this->eligibleSlots($spec, $t, $i)) * $c, 2);
            }
            $total += intdiv($degreeSum, 2);
        }
        return $total;
    }

    // ---------------------------------------------------------------------
    // Generation
    // ---------------------------------------------------------------------

    /**
     * Generate the full category fixture. Returns a flat list of matches:
     *   ['tier'=>int,'points'=>int,'teamA'=>int,'pairA'=>[s,s],'teamB'=>int,'pairB'=>[s,s]]
     * teamA < teamB. Returns null if a valid set could not be built (caller must
     * still verify()).
     *
     * @return array<int, array>|null
     */
    public function generate(array $spec, int $seed = 1): ?array
    {
        $this->seedBase = $seed;
        if (! $this->validate($spec)['valid']) {
            return null;
        }

        $all = [];
        foreach ($spec['tiers'] as $i => $tier) {
            $tierMatches = $this->generateTier($spec, $i, $seed + $i * 7919);
            if ($tierMatches === null) {
                return null;
            }
            $all = array_merge($all, $tierMatches);
        }
        return $all;
    }

    /** Build one tier's matches, or null on failure. */
    private function generateTier(array $spec, int $tierIdx, int $seed): ?array
    {
        $T = $spec['T'];
        $c = (int) $spec['tiers'][$tierIdx]['count'];
        $pts = (int) $spec['tiers'][$tierIdx]['points'];

        // 1. per-team regular (multi)graph of pairs.
        $teamEdges = [];
        $degree = [];
        for ($t = 0; $t < $T; $t++) {
            $E = $this->eligibleSlots($spec, $t, $tierIdx);
            $edges = $this->regularPairs($E, $c, $seed + $t * 131 + 17);
            if ($edges === null) {
                return null;
            }
            $teamEdges[$t] = $edges;
            $degree[$t] = count($edges); // = |E|*c/2
        }

        // 2. no-self-loop multigraph on teams with these degrees.
        $meetings = $this->teamMeetingMultigraph($degree, $seed + 97);
        if ($meetings === null) {
            return null;
        }

        // 3. zip: one unused pair from each side per meeting-edge.
        $ptr = array_fill(0, $T, 0);
        $out = [];
        foreach ($meetings as [$A, $B]) {
            if (! isset($teamEdges[$A][$ptr[$A]], $teamEdges[$B][$ptr[$B]])) {
                return null; // pointer overrun = bug; fail safe, verifier would catch anyway
            }
            $pairA = $teamEdges[$A][$ptr[$A]++];
            $pairB = $teamEdges[$B][$ptr[$B]++];
            $out[] = [
                'tier' => $tierIdx,
                'points' => $pts,
                'teamA' => $A,
                'pairA' => $pairA,
                'teamB' => $B,
                'pairB' => $pairB,
            ];
        }
        // every pair must have been consumed.
        for ($t = 0; $t < $T; $t++) {
            if ($ptr[$t] !== $degree[$t]) {
                return null;
            }
        }
        return $out;
    }

    /**
     * c-regular (multi)graph on the given player slots: each slot appears in
     * exactly c pairs; distinct partners preferred (forced repeats only when
     * c > |nodes|-1). Returns list of [slotA, slotB] (slotA < slotB), or null.
     */
    private function regularPairs(array $nodes, int $c, int $seed): ?array
    {
        $n = count($nodes);
        if ($c === 0) {
            return [];
        }
        if ($n < 2 || ($n * $c) % 2 !== 0) {
            return null;
        }

        for ($attempt = 0; $attempt < $this->restarts; $attempt++) {
            mt_srand($seed + $attempt);

            $residual = array_fill(0, $n, $c);
            $pairUse = [];           // "i-j" => times used (distinctness pressure)
            $edges = [];
            $stuck = false;

            while (true) {
                $active = [];
                for ($i = 0; $i < $n; $i++) {
                    if ($residual[$i] > 0) {
                        $active[] = $i;
                    }
                }
                if (count($active) === 0) {
                    break;
                }

                // pick the neediest node (max residual), random tiebreak.
                usort($active, function ($a, $b) use ($residual) {
                    if ($residual[$a] !== $residual[$b]) {
                        return $residual[$b] <=> $residual[$a];
                    }
                    return mt_rand(0, 1) ? 1 : -1;
                });
                $i = $active[0];

                $cands = array_values(array_filter($active, fn ($j) => $j !== $i));
                if (count($cands) === 0) {
                    $stuck = true;
                    break;
                }

                // prefer an unused partner (distinct), then neediest, random tiebreak.
                usort($cands, function ($a, $b) use ($residual, $pairUse, $i) {
                    $ua = $pairUse[$this->key($i, $a)] ?? 0;
                    $ub = $pairUse[$this->key($i, $b)] ?? 0;
                    if ($ua !== $ub) {
                        return $ua <=> $ub;
                    }
                    if ($residual[$a] !== $residual[$b]) {
                        return $residual[$b] <=> $residual[$a];
                    }
                    return mt_rand(0, 1) ? 1 : -1;
                });
                $j = $cands[0];

                $residual[$i]--;
                $residual[$j]--;
                $pairUse[$this->key($i, $j)] = ($pairUse[$this->key($i, $j)] ?? 0) + 1;
                $lo = min($nodes[$i], $nodes[$j]);
                $hi = max($nodes[$i], $nodes[$j]);
                $edges[] = [$lo, $hi];
            }

            if (! $stuck) {
                $allZero = true;
                foreach ($residual as $r) {
                    if ($r !== 0) {
                        $allZero = false;
                        break;
                    }
                }
                if ($allZero) {
                    return $edges;
                }
            }
        }
        return null;
    }

    /**
     * No-self-loop multigraph on T teams with the given degree sequence, spread
     * as evenly as possible across opponents (balance). Returns a list of
     * meeting-edges [A,B] (A<B), one per match, or null if not realizable.
     *
     * @return array<int, array{0:int,1:int}>|null
     */
    private function teamMeetingMultigraph(array $degree, int $seed): ?array
    {
        $T = count($degree);
        $want = array_sum($degree);
        if ($want % 2 !== 0) {
            return null;
        }
        if ($want === 0) {
            return [];
        }

        for ($attempt = 0; $attempt < $this->restarts; $attempt++) {
            mt_srand($seed + $attempt);

            $residual = $degree;
            $use = [];              // "A-B" => matches so far (balance pressure)
            $edges = [];
            $stuck = false;

            while (true) {
                $active = [];
                for ($t = 0; $t < $T; $t++) {
                    if ($residual[$t] > 0) {
                        $active[] = $t;
                    }
                }
                if (count($active) === 0) {
                    break;
                }

                usort($active, function ($a, $b) use ($residual) {
                    if ($residual[$a] !== $residual[$b]) {
                        return $residual[$b] <=> $residual[$a];
                    }
                    return mt_rand(0, 1) ? 1 : -1;
                });
                $A = $active[0];

                $cands = array_values(array_filter($active, fn ($b) => $b !== $A));
                if (count($cands) === 0) {
                    $stuck = true;
                    break;
                }

                // spread meetings evenly (least-used opponent first), then neediest.
                usort($cands, function ($a, $b) use ($residual, $use, $A) {
                    $ua = $use[$this->key($A, $a)] ?? 0;
                    $ub = $use[$this->key($A, $b)] ?? 0;
                    if ($ua !== $ub) {
                        return $ua <=> $ub;
                    }
                    if ($residual[$a] !== $residual[$b]) {
                        return $residual[$b] <=> $residual[$a];
                    }
                    return mt_rand(0, 1) ? 1 : -1;
                });
                $B = $cands[0];

                $residual[$A]--;
                $residual[$B]--;
                $use[$this->key($A, $B)] = ($use[$this->key($A, $B)] ?? 0) + 1;
                $edges[] = [min($A, $B), max($A, $B)];
            }

            if (! $stuck) {
                $allZero = true;
                foreach ($residual as $r) {
                    if ($r !== 0) {
                        $allZero = false;
                        break;
                    }
                }
                if ($allZero) {
                    return $edges;
                }
            }
        }
        return null;
    }

    private function key(int $a, int $b): string
    {
        return $a < $b ? "$a-$b" : "$b-$a";
    }

    // ---------------------------------------------------------------------
    // Verification (hard gate)
    // ---------------------------------------------------------------------

    /**
     * Returns null if every hard post-condition holds, else a Spanish reason.
     * Also returns, via &$quality, soft metrics (repeated partners / repeated
     * exact matchups) that the generator minimizes but does not hard-forbid.
     */
    public function verify(array $spec, array $matches, ?array &$quality = null): ?string
    {
        $T = $spec['T'];

        // expected per (team,slot,tier) counts.
        $expected = [];   // "team:slot:tier" => count
        foreach ($spec['tiers'] as $i => $tier) {
            $c = (int) $tier['count'];
            for ($t = 0; $t < $T; $t++) {
                foreach ($this->eligibleSlots($spec, $t, $i) as $s) {
                    $expected["$t:$s:$i"] = $c;
                }
            }
        }

        $seenPerPlayerTier = [];
        $partnersPerPlayerTier = [];  // "team:slot:tier" => [partnerSlot => times]
        $matchupUse = [];             // exact 4-player matchup => times
        $perMeeting = [];

        foreach ($matches as $m) {
            $i = $m['tier'];
            $A = $m['teamA'];
            $B = $m['teamB'];
            [$a1, $a2] = $m['pairA'];
            [$b1, $b2] = $m['pairB'];

            if ($A === $B) {
                return 'Un partido enfrenta a dos parejas del mismo equipo.';
            }
            if ($A > $B) {
                return 'Orden de equipos no canónico (teamA debe ser < teamB).';
            }
            if ($a1 === $a2 || $b1 === $b2) {
                return 'Una pareja repite al mismo jugador.';
            }

            // membership + eligibility of all four players.
            foreach ([[$A, $a1], [$A, $a2], [$B, $b1], [$B, $b2]] as [$tm, $sl]) {
                if (! isset($expected["$tm:$sl:$i"])) {
                    return "Un jugador (equipo " . ($tm + 1) . ", lugar $sl) juega una entrada para la que no está habilitado o no existe.";
                }
            }

            foreach ([[$A, $a1], [$A, $a2], [$B, $b1], [$B, $b2]] as [$tm, $sl]) {
                $k = "$tm:$sl:$i";
                $seenPerPlayerTier[$k] = ($seenPerPlayerTier[$k] ?? 0) + 1;
            }

            // partner tracking (soft).
            foreach ([[$A, $a1, $a2], [$A, $a2, $a1], [$B, $b1, $b2], [$B, $b2, $b1]] as [$tm, $sl, $pt]) {
                $k = "$tm:$sl:$i";
                $partnersPerPlayerTier[$k][$pt] = ($partnersPerPlayerTier[$k][$pt] ?? 0) + 1;
            }

            // exact matchup (soft).
            $sa = [$a1, $a2];
            sort($sa);
            $sb = [$b1, $b2];
            sort($sb);
            $mk = "$A:" . implode(',', $sa) . "|$B:" . implode(',', $sb) . "|t$i";
            $matchupUse[$mk] = ($matchupUse[$mk] ?? 0) + 1;

            $tk = $this->key($A, $B);
            $perMeeting[$tk] = ($perMeeting[$tk] ?? 0) + 1;
        }

        // hard: exact per-player-per-tier counts.
        foreach ($expected as $k => $want) {
            $got = $seenPerPlayerTier[$k] ?? 0;
            if ($got !== $want) {
                [$t, $s, $i] = explode(':', $k);
                $pts = $spec['tiers'][(int) $i]['points'];
                return "El jugador (equipo " . ($t + 1) . ", lugar $s) juega $got partidos de {$pts} pts; deberían ser $want.";
            }
        }
        // hard: no stray participations beyond expected.
        foreach ($seenPerPlayerTier as $k => $got) {
            if (! isset($expected[$k])) {
                return 'Un jugador aparece en una entrada para la que no se esperaba.';
            }
        }
        // hard: total count.
        if (count($matches) !== $this->totalMatches($spec)) {
            return 'Número total de partidos incorrecto.';
        }

        // soft metrics.
        $repPartners = 0;
        foreach ($partnersPerPlayerTier as $k => $partners) {
            foreach ($partners as $times) {
                if ($times > 1) {
                    $repPartners += $times - 1;
                }
            }
        }
        $repMatchups = 0;
        foreach ($matchupUse as $times) {
            if ($times > 1) {
                $repMatchups += $times - 1;
            }
        }
        $quality = [
            'repeated_partner_instances' => intdiv($repPartners, 2), // each counted from both ends
            'repeated_exact_matchups' => $repMatchups,
            'per_meeting' => $perMeeting,
        ];

        return null;
    }

    // ---------------------------------------------------------------------
    // Orchestration
    // ---------------------------------------------------------------------

    /**
     * validate → generate → verify in one call. Never returns matches that fail
     * verification. Shape mirrors the old planner's plan() for easy wiring.
     *
     * @return array{valid:bool, reason:?string, diag:array, total:?int,
     *               warning:?string, matches:?array, quality:?array, error:?string}
     */
    public function plan(array $spec, int $seed = 1): array
    {
        $v = $this->validate($spec);
        if (! $v['valid']) {
            return ['valid' => false, 'reason' => $v['reason'], 'diag' => $v['tiers'],
                    'total' => null, 'warning' => null, 'matches' => null, 'quality' => null, 'error' => null];
        }

        $warning = ($spec['T'] > $this->softTeamWarnAbove)
            ? "Con más de {$this->softTeamWarnAbove} equipos la generación puede tardar en configuraciones muy densas; revisa el resultado."
            : null;

        $matches = $this->generate($spec, $seed);
        $base = ['valid' => true, 'reason' => null, 'diag' => $v['tiers'],
                 'total' => $this->totalMatches($spec), 'warning' => $warning];

        if ($matches === null) {
            return $base + ['matches' => null, 'quality' => null,
                'error' => 'No se pudo generar un rol válido. Ajusta jugadores habilitados o las cantidades por entrada.'];
        }

        $quality = null;
        $err = $this->verify($spec, $matches, $quality);
        if ($err !== null) {
            return $base + ['matches' => null, 'quality' => null,
                'error' => "La verificación del rol falló ($err). No se guardó nada."];
        }

        return $base + ['matches' => $matches, 'quality' => $quality, 'error' => null];
    }
}
