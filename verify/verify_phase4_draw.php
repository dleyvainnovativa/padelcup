<?php
// Phase 4 end-to-end logic check. Ports TeamPlayerDrawService's mapping (spec
// build → planner → pair dedup → GameMatch rows) in pure PHP and asserts the
// persisted fixture would be correct: per-player per-tier counts, same-team
// pairs, cross-team matches, tier stamping, totals. DB integration click-tested.
require __DIR__ . '/../app/Services/TeamRoundRobin/TeamPlayerPlanner.php';
use App\Services\TeamRoundRobin\TeamPlayerPlanner;

$planner = new TeamPlayerPlanner();
$fails = 0; $checks = 0;
function ok($l){ global $checks; $checks++; echo "  OK  $l\n"; }
function bad($l,$w){ global $fails,$checks; $checks++; $fails++; echo "  FAIL $l — $w\n"; }

/**
 * Simulate the draw: given T, J, tiers and per-(team,slot) explicit eligibility
 * (tier indices), plan and map to fixtures exactly like TeamPlayerDrawService.
 * Returns [fixtures, pairs, specTotal, planError].
 *   player id = team*100 + slot.
 */
function simulateDraw(TeamPlayerPlanner $p, int $T, int $J, array $tiers, array $elig, int $seed = 7): array {
    $spec = ['T'=>$T,'J'=>$J,'tiers'=>$tiers,'eligibility'=>$elig];
    $plan = $p->plan($spec, $seed);
    if ($plan['matches'] === null) return [null, null, null, $plan['error'] ?? $plan['reason']];

    $pairCache = [];   // "team:lo-hi" => pairId
    $pairs = [];       // pairId => ['team'=>, 'players'=>[pA,pB]]
    $nextPair = 1;
    $pairFor = function(int $team, array $slots) use (&$pairCache,&$pairs,&$nextPair) {
        sort($slots); [$lo,$hi]=$slots; $k="$team:$lo-$hi";
        if (!isset($pairCache[$k])) {
            $pairCache[$k]=$nextPair;
            $pairs[$nextPair]=['team'=>$team,'players'=>[$team*100+$lo, $team*100+$hi]];
            $nextPair++;
        }
        return $pairCache[$k];
    };
    $fixtures = [];
    foreach ($plan['matches'] as $m) {
        $fixtures[] = [
            'tier' => $m['tier'],
            'pairA' => $pairFor($m['teamA'], $m['pairA']),
            'pairB' => $pairFor($m['teamB'], $m['pairB']),
        ];
    }
    return [$fixtures, $pairs, $p->totalMatches($spec), null];
}

/** Assert a simulated draw is internally correct for the given expected per-(team,slot,tier) counts. */
function assertDraw(string $label, TeamPlayerPlanner $p, int $T, int $J, array $tiers, array $elig, array $expected): void {
    [$fx, $pairs, $total, $err] = simulateDraw($p, $T, $J, $tiers, $elig);
    if ($err !== null) { bad($label, "plan failed: $err"); return; }

    // total
    if (count($fx) !== $total) { bad($label, "fixtures ".count($fx)." != total $total"); return; }

    // per-player per-tier counts + same-team pairs + cross-team matches
    $seen = []; // "pid:tier" => n
    foreach ($fx as $f) {
        $pa = $pairs[$f['pairA']]; $pb = $pairs[$f['pairB']];
        if ($pa['team'] === $pb['team']) { bad($label, "same-team match"); return; }
        foreach ([$pa, $pb] as $pr) {
            // same-team pair
            $t0 = intdiv($pr['players'][0], 100); $t1 = intdiv($pr['players'][1], 100);
            if ($t0 !== $t1 || $t0 !== $pr['team']) { bad($label, "pair not same-team"); return; }
            if ($pr['players'][0] === $pr['players'][1]) { bad($label, "player paired with self"); return; }
            foreach ($pr['players'] as $pid) { $seen["$pid:{$f['tier']}"] = ($seen["$pid:{$f['tier']}"] ?? 0) + 1; }
        }
    }
    foreach ($expected as $k => $want) {
        $got = $seen[$k] ?? 0;
        if ($got !== $want) { bad($label, "player-tier $k played $got, expected $want"); return; }
    }
    // no stray participation
    foreach ($seen as $k => $got) {
        if (! array_key_exists($k, $expected)) { bad($label, "stray participation $k=$got"); return; }
    }
    ok("$label (".count($fx)." matches, ".count($pairs)." pairs)");
}

echo "=== A. homogeneous: T=3 J=4, 3@1 + 2@2 + 1@3 (all eligible) ===\n";
$tiers = [['points'=>1,'count'=>3],['points'=>2,'count'=>2],['points'=>3,'count'=>1]];
$exp = [];
for ($t=0;$t<3;$t++) for ($s=0;$s<4;$s++) { $pid=$t*100+$s; $exp["$pid:0"]=3; $exp["$pid:1"]=2; $exp["$pid:2"]=1; }
assertDraw('homogeneous 18-match', $planner, 3, 4, $tiers, [], $exp);

echo "\n=== B. heterogeneous feasible: T=3 J=4, 2@1 + 2@2; team0 p2,p3 only tier 2pt ===\n";
$tiers2 = [['points'=>1,'count'=>2],['points'=>2,'count'=>2]];
$elig2 = [0 => [2 => [1], 3 => [1]]]; // team0 slots 2,3 eligible only for tier index 1 (2pt)
$exp2 = [];
for ($t=0;$t<3;$t++) for ($s=0;$s<4;$s++) {
    $pid=$t*100+$s;
    $restricted = ($t===0 && ($s===2 || $s===3));
    $exp2["$pid:0"] = $restricted ? null : 2;  // 1pt tier
    $exp2["$pid:1"] = 2;                        // 2pt tier (all eligible)
    if ($exp2["$pid:0"] === null) unset($exp2["$pid:0"]);
}
assertDraw('heterogeneous', $planner, 3, 4, $tiers2, $elig2, $exp2);

echo "\n=== C. tier stamping: every fixture's tier is a real schedule index ===\n";
[$fx,$pairs,$total,$err] = simulateDraw($planner, 3, 4, $tiers, [], 7);
$badvald = 0;
foreach ($fx as $f) { if ($f['tier'] < 0 || $f['tier'] > 2) $badval = ($badval ?? 0) + 1; }
(($badval ?? 0) === 0) ? ok("all ".count($fx)." fixtures carry tier in [0,2]") : bad("tier range", ($badval)." out of range");

echo "\n";
echo ($fails === 0) ? "ALL GREEN - $checks checks\n" : "$fails of $checks FAILED\n";
exit($fails === 0 ? 0 : 1);
