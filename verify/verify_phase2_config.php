<?php
// Cross-checks the config UI's JS feasibility math against the server-side
// TeamPlayerPlanner, and the StoreCategoryRequest spec-building path.
// Dev artifact — needs the Phase 1 planner on disk next to app/.
require __DIR__ . '/../app/Services/TeamRoundRobin/TeamPlayerPlanner.php';
use App\Services\TeamRoundRobin\TeamPlayerPlanner;

$p = new TeamPlayerPlanner();
$fails = 0; $checks = 0;
function ok($l){ global $checks; $checks++; echo "  OK  $l\n"; }
function bad($l,$w){ global $fails,$checks; $checks++; $fails++; echo "  FAIL $l — $w\n"; }

// Port of the view's JS tierOk(c): J*c even AND (J*c/2) % (T-1) == 0.
function jsTierOk(int $T, int $J, int $c): bool {
    if ($c < 1 || $T < 2 || $J < 2) return false;
    $part = $J * $c;
    return $part % 2 === 0 && intdiv($part, 2) % ($T - 1) === 0;
}

echo "=== JS tierOk formula matches planner->allowedCounts across grid ===\n";
$mismatch = 0;
for ($T = 2; $T <= 8; $T++) {
    for ($J = 2; $J <= 16; $J++) {
        $planAllowed = $p->allowedCounts($T, $J, 24);
        for ($c = 1; $c <= 24; $c++) {
            $js = jsTierOk($T, $J, $c);
            $srv = in_array($c, $planAllowed, true);
            if ($js !== $srv) { $mismatch++; echo "    mismatch T=$T J=$J c=$c\n"; }
        }
    }
}
$mismatch === 0 ? ok("UI and server agree on every (T2-8, J2-16, c1-24)") : bad("formula parity", "$mismatch mismatches");

echo "\n=== StoreCategoryRequest spec path: homogeneous validate ===\n";
$specValid = ['T'=>3,'J'=>4,'tiers'=>[['points'=>1,'count'=>3],['points'=>2,'count'=>2],['points'=>3,'count'=>1]]];
$r = $p->validate($specValid);
$r['valid'] ? ok("J=4, 3@1+2@2+1@3 -> valid") : bad("valid schedule", $r['reason']);

$specBad = ['T'=>3,'J'=>3,'tiers'=>[['points'=>1,'count'=>1]]]; // 3*1 odd
$r = $p->validate($specBad);
(! $r['valid']) ? ok("J=3,c=1 -> blocked: ".$r['reason']) : bad("odd schedule", "not blocked");

$tot = $p->totalMatches($specValid);
$tot === 18 ? ok("totalMatches = 18") : bad("totalMatches", "got $tot");

echo "\n";
echo ($fails === 0) ? "ALL GREEN - $checks checks\n" : "$fails of $checks FAILED\n";
exit($fails === 0 ? 0 : 1);
