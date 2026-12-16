<?php
/**
 * verify_fixtures.php — logic check for Phase 3 (no Laravel).
 *   php verify/verify_fixtures.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// --- round robin (circle method), mirrors FixtureGenerator -------------------
function roundRobin(array $teams): array {
    $ids = $teams;
    if (count($ids) % 2 === 1) $ids[] = null; // bye
    $n = count($ids); $rounds = $n - 1; $half = intdiv($n,2);
    $arr = $ids; $fixtures = [];
    for ($r=0; $r<$rounds; $r++) {
        for ($i=0; $i<$half; $i++) {
            $h=$arr[$i]; $a=$arr[$n-1-$i];
            if ($h!==null && $a!==null) $fixtures[] = [$r+1, $h, $a];
        }
        $fixed=$arr[0]; $rest=array_slice($arr,1); array_unshift($rest, array_pop($rest));
        $arr = array_merge([$fixed],$rest);
    }
    return $fixtures;
}
function pairKey($a,$b){ return $a<$b ? "$a-$b" : "$b-$a"; }

// even: 4 teams
$f = roundRobin([1,2,3,4]);
$keys = array_map(fn($x)=>pairKey($x[1],$x[2]), $f);
check('4 teams → 6 games', count($f) === 6);
check('4 teams → every pair once', count(array_unique($keys)) === 6);
check('4 teams → 3 rounds', max(array_column($f,0)) === 3);
$perRound = array_count_values(array_column($f,0));
check('4 teams → 2 games per round', $perRound[1]===2 && $perRound[2]===2 && $perRound[3]===2);

// odd: 5 teams → each plays 4, total 10 games, 5 rounds, each round 2 games (one bye)
$f5 = roundRobin([1,2,3,4,5]);
$keys5 = array_map(fn($x)=>pairKey($x[1],$x[2]), $f5);
check('5 teams → 10 games', count($f5) === 10);
check('5 teams → every pair once', count(array_unique($keys5)) === 10);
check('5 teams → 5 rounds', max(array_column($f5,0)) === 5);
// each team appears exactly 4 times (plays everyone once)
$appear = [];
foreach ($f5 as $x){ $appear[$x[1]]=($appear[$x[1]]??0)+1; $appear[$x[2]]=($appear[$x[2]]??0)+1; }
check('5 teams → each team plays 4 games', count(array_unique($appear))===1 && reset($appear)===4);

// --- scheduler constraints (mini greedy) ------------------------------------
// slots per day, courts capacity, no player double-book, availability off/window.
function toMin($hhmm){ [$h,$m]=explode(':',$hhmm); return $h*60+$m; }
function schedule(array $matchups, array $days, array $windows, int $dayStart, int $dayEnd, int $slot, int $courts): array {
    $slots=[]; for($t=$dayStart; $t+$slot<=$dayEnd; $t+=$slot) $slots[]=$t;
    $busy=[]; $load=[]; $out=[];
    foreach ($matchups as $mid=>$players) {
        $placed=false;
        foreach ($days as $day) {
            // off check
            $off=false; foreach($players as $p){ $w=$windows[$p][$day]??null; if($w && !empty($w['off'])) $off=true; }
            if ($off) continue;
            foreach ($slots as $s) {
                if (($load[$day][$s]??0) >= $courts) continue;
                // window fit
                $fits=true; foreach($players as $p){ $w=$windows[$p][$day]??null; if(!$w) continue;
                    if(!empty($w['from']) && $s < toMin($w['from'])) $fits=false;
                    if(!empty($w['until']) && $s+$slot > toMin($w['until'])) $fits=false; }
                if(!$fits) continue;
                $clash=false; foreach($players as $p){ if(!empty($busy[$p][$day][$s])){ $clash=true; break; } }
                if($clash) continue;
                $out[$mid]=[$day,$s]; $load[$day][$s]=($load[$day][$s]??0)+1;
                foreach($players as $p) $busy[$p][$day][$s]=true; $placed=true; break 2;
            }
        }
        if(!$placed) $out[$mid]=null;
    }
    return $out;
}
$days=['2026-06-01'];
// m1 and m2 share player 'ana' → must be different slots.
$res = schedule([
    'm1'=>['ana','bea'], 'm2'=>['ana','cris'],
], $days, [], 540, 720, 90, 4);
check('shared player → different slots', $res['m1'][1] !== $res['m2'][1]);

// court capacity 1 → two disjoint matchups still serialize.
$res2 = schedule(['m1'=>['a','b'],'m2'=>['c','d']], $days, [], 540, 720, 90, 1);
check('1 court → disjoint matchups serialize', $res2['m1'][1] !== $res2['m2'][1]);
// court capacity 2 → they can share a slot.
$res3 = schedule(['m1'=>['a','b'],'m2'=>['c','d']], $days, [], 540, 720, 90, 2);
check('2 courts → disjoint matchups parallel', $res3['m1'][1] === $res3['m2'][1]);

// availability window: 'ana' only from 18:00 → slot must be >= 18:00.
$res4 = schedule(['m1'=>['ana','bea']], $days, ['ana'=>['2026-06-01'=>['from'=>'18:00','until'=>null]]], 540, 1260, 90, 2);
check('window respected (from 18:00)', $res4['m1'][1] >= toMin('18:00'));

// off day → unscheduled when only that day exists.
$res5 = schedule(['m1'=>['ana','bea']], $days, ['ana'=>['2026-06-01'=>['off'=>true]]], 540, 720, 90, 2);
check('player off that day → unscheduled', $res5['m1'] === null);

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
