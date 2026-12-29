<?php

/**
 * Standalone verifier for TeamPlayerPlanner (Phase 1). No Laravel, no DB.
 * Run:  php verify/verify_team_player_planner.php
 *
 * Proves: (a) full sweep of the realistic range (homogeneous, all players
 * eligible for all tiers) generates + verifies; (b) the validator correctly
 * BLOCKS infeasible eligibility; (c) Daniel's acceptance examples reproduce;
 * (d) a feasible heterogeneous-eligibility case generates + verifies.
 */

require __DIR__ . '/../app/Services/TeamRoundRobin/TeamPlayerPlanner.php';

use App\Services\TeamRoundRobin\TeamPlayerPlanner;

$planner = new TeamPlayerPlanner();
$fails = 0;
$checks = 0;

function ok(string $label): void
{
    global $checks;
    $checks++;
    echo "  \033[32mOK\033[0m  $label\n";
}
function bad(string $label, string $why): void
{
    global $fails, $checks;
    $checks++;
    $fails++;
    echo "  \033[31mFAIL\033[0m $label  — $why\n";
}

/** Assert plan() produced a verified fixture; returns the result. */
function expectValid(TeamPlayerPlanner $p, array $spec, string $label, int $seed = 1): ?array
{
    $r = $p->plan($spec, $seed);
    if (! $r['valid']) {
        bad($label, 'validate rechazó: ' . $r['reason']);
        return null;
    }
    if ($r['error'] !== null) {
        bad($label, 'plan error: ' . $r['error']);
        return null;
    }
    // independent re-verify (belt and suspenders).
    $q = null;
    $err = $p->verify($spec, $r['matches'], $q);
    if ($err !== null) {
        bad($label, 're-verify: ' . $err);
        return null;
    }
    ok($label . "  (total={$r['total']}, repPar- {$q['repeated_partner_instances']}, repMatch {$q['repeated_exact_matchups']})");
    return $r;
}

/** Assert validate() blocks a spec. */
function expectBlocked(TeamPlayerPlanner $p, array $spec, string $label): void
{
    $v = $p->validate($spec);
    if ($v['valid']) {
        bad($label, 'validate aceptó una config que debía bloquear');
        return;
    }
    ok($label . '  (bloqueado: ' . $v['reason'] . ')');
}

echo "\n=== A. Sweep: realistic range, homogeneous (all eligible) ===\n";
// For each (T, J) and each single-tier count c allowed by allowedCounts(),
// a single-tier category must generate + verify. Then a 3-tier combo too.
$sweepFails = 0;
$sweepRuns = 0;
for ($T = 2; $T <= 7; $T++) {
    for ($J = 2; $J <= 12; $J++) {
        $allowed = $planner->allowedCounts($T, $J, 12);
        foreach ($allowed as $c) {
            $spec = ['T' => $T, 'J' => $J, 'tiers' => [['points' => 1, 'count' => $c]]];
            $r = $planner->plan($spec, 1234);
            $sweepRuns++;
            if (! $r['valid'] || $r['error'] !== null) {
                $sweepFails++;
                echo "    miss T=$T J=$J c=$c: " . ($r['reason'] ?? $r['error']) . "\n";
                continue;
            }
            $q = null;
            if ($planner->verify($spec, $r['matches'], $q) !== null) {
                $sweepFails++;
                echo "    verify miss T=$T J=$J c=$c\n";
            }
        }
    }
}
if ($sweepFails === 0) {
    ok("single-tier sweep T2-7 × J2-12 × allowed c: $sweepRuns configs, 0 failures");
} else {
    bad('single-tier sweep', "$sweepFails / $sweepRuns failed");
}

// Multi-tier combos across the realistic range.
$comboFails = 0;
$comboRuns = 0;
for ($T = 2; $T <= 7; $T++) {
    foreach ([4, 6, 8, 10] as $J) {
        // pick up to three allowed counts as a 1/2/3-pt schedule.
        $allowed = $planner->allowedCounts($T, $J, 8);
        if (count($allowed) < 1) {
            continue;
        }
        $tiers = [];
        $vals = array_slice($allowed, 0, 3);
        foreach ($vals as $k => $c) {
            $tiers[] = ['points' => $k + 1, 'count' => $c];
        }
        $spec = ['T' => $T, 'J' => $J, 'tiers' => $tiers];
        $r = $planner->plan($spec, 55);
        $comboRuns++;
        if (! $r['valid'] || $r['error'] !== null) {
            $comboFails++;
            echo "    combo miss T=$T J=$J: " . ($r['reason'] ?? $r['error']) . "\n";
        }
    }
}
if ($comboFails === 0) {
    ok("multi-tier combo sweep: $comboRuns configs, 0 failures");
} else {
    bad('multi-tier combo sweep', "$comboFails / $comboRuns failed");
}

echo "\n=== B. Acceptance: Daniel's example (T=3, J=4, 3@1 + 2@2 + 1@3) ===\n";
$spec = ['T' => 3, 'J' => 4, 'tiers' => [
    ['points' => 1, 'count' => 3],
    ['points' => 2, 'count' => 2],
    ['points' => 3, 'count' => 1],
]];
$r = expectValid($planner, $spec, 'all eligible, M=6/player');
if ($r) {
    // M = 6/player; 12 players × 6 = 72 participations ÷ 4 per match = 18 matches.
    $expectTotal = 18;
    $r['total'] === $expectTotal ? ok("total = $expectTotal") : bad('total', "got {$r['total']} want $expectTotal");
    // distinct partners expected (c<=J-1 in every tier) → 0 repeated partners.
    $q = null;
    $planner->verify($spec, $r['matches'], $q);
    $q['repeated_partner_instances'] === 0
        ? ok('distinct partners within every tier (0 repeats)')
        : bad('partner rotation', "repeated={$q['repeated_partner_instances']}");
}

echo "\n=== C. Eligibility: the odd-9 infeasible case must BLOCK ===\n";
// 2da varonil shape: T=3, J=4, tier c=3 at 1pt; one player on team0 eligible
// only for the 2pt/3pt tiers → 3 eligible × 3 = 9 (odd) in the 1pt tier.
$spec = ['T' => 3, 'J' => 4, 'tiers' => [
    ['points' => 1, 'count' => 3],
    ['points' => 2, 'count' => 2],
    ['points' => 3, 'count' => 1],
], 'eligibility' => [
    0 => [0 => [1, 2]], // team0, slot0: only tiers 1 and 2 (2pt, 3pt)
]];
expectBlocked($planner, $spec, 'restricted player makes 1pt tier odd → blocked');

echo "\n=== D. Eligibility: a FEASIBLE heterogeneous case generates ===\n";
// Single 2pt tier, T=3: team2 fields only 2 of its 4 players (others not eligible).
// degrees d = [4,4,2] → sum 10, max 4 <= 6 → realizable; team2's pair repeats.
$spec = ['T' => 3, 'J' => 4, 'tiers' => [['points' => 2, 'count' => 2]],
    'eligibility' => [
        2 => [2 => [], 3 => []], // team2 slots 2,3 eligible for NO tier
    ]];
$r = expectValid($planner, $spec, 'uneven rosters (4/4/2) still generates');
if ($r) {
    // team2 slot0 and slot1 each play 2; teams 0,1 each have 4 players × 2 = 8 part. → 4 matches each
    $q = null;
    $planner->verify($spec, $r['matches'], $q);
    ok('per-meeting spread: ' . json_encode($q['per_meeting']));
}

echo "\n=== E. Guard: impossible single-tier blocked, allowedCounts honored ===\n";
// T=3, J=3, c=1 → 3 eligible × 1 = 3 (odd) → block.
expectBlocked($planner, ['T' => 3, 'J' => 3, 'tiers' => [['points' => 1, 'count' => 1]]],
    'T=3 J=3 c=1 (odd within team) → blocked');
// T=3, elig=3: balance needs 3c/2 divisible by 2 → c multiple of 4. So c=4 in,
// c=1 and c=2 out (both leave an un-pairable/odd tier for T=3,J=3).
$ac = $planner->allowedCounts(3, 3, 8);
in_array(4, $ac, true) && ! in_array(1, $ac, true) && ! in_array(2, $ac, true)
    ? ok('allowedCounts(3,3) = [' . implode(',', $ac) . '] (only multiples of 4)')
    : bad('allowedCounts(3,3)', '[' . implode(',', $ac) . ']');

echo "\n";
echo "========================================\n";
if ($fails === 0) {
    echo "\033[32mALL GREEN\033[0m — $checks checks passed\n";
    exit(0);
}
echo "\033[31m$fails of $checks checks FAILED\033[0m\n";
exit(1);
