<?php
// Phase 3a logic check. The leader portal shows a WITHIN-TEAM tier feasibility
// (e eligible players, count c): ok iff e>=2 and e*c even; this team's matches
// in the tier = e*c/2. Cross-team balance is the manager's generation gate.
// Here we prove: (1) the rule's internal consistency, and (2) that it is a
// correct *necessary* subset of the full planner feasibility — i.e. every count
// the planner allows (homogeneous, e=J) also passes the leader within-team rule,
// so the leader view never contradicts the server.
require __DIR__ . '/../app/Services/TeamRoundRobin/TeamPlayerPlanner.php';
use App\Services\TeamRoundRobin\TeamPlayerPlanner;

$p = new TeamPlayerPlanner();
$fails = 0; $checks = 0;
function ok($l){ global $checks; $checks++; echo "  OK  $l\n"; }
function bad($l,$w){ global $fails,$checks; $checks++; $fails++; echo "  FAIL $l — $w\n"; }

// Port of the view's JS.
function leaderTierOk(int $e, int $c): bool { return $e >= 2 && ($e * $c) % 2 === 0; }
function leaderTierMatches(int $e, int $c): int { return leaderTierOk($e, $c) ? intdiv($e * $c, 2) : 0; }

echo "=== 1. within-team rule internal consistency ===\n";
$bad1 = 0;
for ($e = 0; $e <= 20; $e++) {
    for ($c = 1; $c <= 12; $c++) {
        $okr = leaderTierOk($e, $c);
        if ($okr && (($e * $c) % 2 !== 0 || $e < 2)) { $bad1++; }
        if ($okr && leaderTierMatches($e, $c) !== intdiv($e * $c, 2)) { $bad1++; }
        if (! $okr && leaderTierMatches($e, $c) !== 0) { $bad1++; }
    }
}
$bad1 === 0 ? ok("tierOk/tierMatches consistent across e0-20 × c1-12") : bad("consistency", "$bad1 violations");

echo "\n=== 2. planner-allowed counts always pass the within-team rule (e=J) ===\n";
$bad2 = 0; $n = 0;
for ($T = 2; $T <= 8; $T++) {
    for ($J = 2; $J <= 16; $J++) {
        foreach ($p->allowedCounts($T, $J, 24) as $c) {
            $n++;
            if (! leaderTierOk($J, $c)) { $bad2++; echo "    planner allows T=$T J=$J c=$c but leader rule rejects\n"; }
        }
    }
}
$bad2 === 0 ? ok("$n allowed (T,J,c) all pass the leader within-team rule") : bad("subset", "$bad2 contradictions");

echo "\n=== 3. default-all eligibility: empty set resolves to every tier ===\n";
// Mirror TeamRosterEntry::eligibleTierIds(): explicit set wins, empty => all.
function resolveElig(array $explicit, array $allTierIds): array {
    return count($explicit) > 0 ? array_values($explicit) : array_values($allTierIds);
}
$all = [10, 11, 12];
resolveElig([], $all) === $all ? ok("empty pivot -> all tiers") : bad("default-all", "mismatch");
resolveElig([11], $all) === [11] ? ok("explicit [11] -> [11]") : bad("explicit", "mismatch");

echo "\n";
echo ($fails === 0) ? "ALL GREEN - $checks checks\n" : "$fails of $checks FAILED\n";
exit($fails === 0 ? 0 : 1);
