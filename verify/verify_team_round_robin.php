<?php
/**
 * Standalone CLI check for TeamRoundRobinPlanner — no Laravel boot needed.
 * Run:  php verify/verify_team_round_robin.php
 */

require __DIR__ . '/../app/Services/TeamRoundRobin/TeamRoundRobinPlanner.php';

use App\Services\TeamRoundRobin\TeamRoundRobinPlanner;

$P = new TeamRoundRobinPlanner();
$fails = 0;
function check(bool $cond, string $label): void {
    global $fails;
    echo ($cond ? "PASS " : "FAIL ") . $label . "\n";
    if (! $cond) $fails++;
}

echo "== validation / acceptance examples ==\n";
foreach ([[3,2,3,true],[4,2,2,false],[4,2,3,true],[3,2,5,false]] as [$t,$p,$m,$exp]) {
    $v = $P->validate($t,$p,$m);
    check($v['valid'] === $exp, "validate T=$t P=$p M=$m -> " . ($v['valid']?'valid':'invalid') . ($v['reason'] ? " ({$v['reason']})" : ''));
}
check($P->allowedMatchesPerPair(4,2) === [3,6], "allowed M (T=4,P=2) = [" . implode(',', $P->allowedMatchesPerPair(4,2)) . "] expect [3,6]");
check($P->allowedMatchesPerPair(3,2) === [1,2,3,4], "allowed M (T=3,P=2) = [" . implode(',', $P->allowedMatchesPerPair(3,2)) . "]");

echo "\n== generate + verify (acceptance valids + realistic) ==\n";
foreach ([[3,2,3,3,9],[4,2,3,2,12]] as [$t,$p,$m,$ek,$et]) {
    $res = $P->plan($t,$p,$m);
    check($res['error']===null && $res['matches']!==null && $res['K']===$ek && $res['total']===$et,
        "plan T=$t P=$p M=$m -> K={$res['K']} total={$res['total']} " . ($res['error'] ?? 'OK'));
}
// Realistic padel sizes, incl. the next tournament (T=3) and bigger squads/categories.
foreach ([[3,2,2],[3,3,2],[3,4,3],[3,6,4],[4,3,3],[5,2,4],[6,3,5],[7,4,6]] as [$t,$p,$m]) {
    // snap M to a valid value if needed
    $allowed = $P->allowedMatchesPerPair($t,$p);
    if (! in_array($m, $allowed, true)) $m = $allowed[intdiv(count($allowed),2)];
    $res = $P->plan($t,$p,$m);
    $err = $res['matches']!==null ? $P->verify($t,$p,$m,$res['matches']) : ($res['error'] ?? 'no generado');
    check($res['matches']!==null && $err===null, "plan T=$t P=$p M=$m -> K={$res['K']} total={$res['total']} verify=" . ($err ?? 'OK'));
}

echo "\n== full sweep T 2..7, P 1..6, every allowed M (expect 0 failures) ==\n";
$tot=0; $swf=0;
for ($t=2; $t<=7; $t++) {
    for ($p=1; $p<=6; $p++) {
        foreach ($P->allowedMatchesPerPair($t,$p) as $m) {
            $tot++;
            $res = $P->plan($t,$p,$m);
            $bad = $res['matches']===null ? ($res['error'] ?? 'null') : $P->verify($t,$p,$m,$res['matches']);
            if ($bad !== null) { echo "  FAIL T=$t P=$p M=$m: $bad\n"; $swf++; }
        }
    }
}
echo "swept $tot combos — failures: $swf\n";
check($swf === 0, "every valid (T,P,M) with T<=7 generates + verifies");

echo "\n== invalid-input messaging (shows reason + allowed M) ==\n";
$bad = $P->plan(4,2,2);
check($bad['valid']===false && str_contains((string)$bad['reason'], '3, 6'),
    "T=4 P=2 M=2 rejected with allowed list: " . $bad['reason']);

echo "\n" . ($fails===0 ? "ALL GREEN" : "$fails FAILURES") . "\n";
exit($fails === 0 ? 0 : 1);
