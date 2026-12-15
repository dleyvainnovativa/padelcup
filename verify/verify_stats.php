<?php
/**
 * verify_stats.php — logic check for TournamentStatsService aggregation (no Laravel).
 *   php verify/verify_stats.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// Fixture: players (norm + reachable), and pairs per tournament (chronological t1,t2,t3).
$players = [ // id => [norm, reachable]
    1=>['ana',true], 2=>['bea',false], 3=>['cris',true], 4=>['dani',false], 5=>['eva',true],
];
// pairs: [tournament, is_singles, p1, p2]
$pairs = [
    ['t1', false, 1, 2],   // ana, bea
    ['t1', false, 3, 4],   // cris, dani
    ['t2', false, 1, 3],   // ana, cris (both repeat)
    ['t2', true,  5, null],// eva (singles)
    ['t3', false, 1, 5],   // ana (repeat), eva (repeat)
];

// Replicate the service aggregation.
$tournamentNorms = []; $global = []; $entries = 0; $reach = []; $singles=0; $doubles=0;
foreach ($pairs as [$t,$sing,$a,$b]) {
    $sing ? $singles++ : $doubles++;
    foreach (array_filter([$a,$b], fn($x)=>$x!==null) as $pid) {
        [$norm,$r] = $players[$pid];
        $entries++;
        if (!isset($tournamentNorms[$t][$norm])) { $tournamentNorms[$t][$norm]=true; $global[$norm]=($global[$norm]??0)+1; }
        if ($r) $reach[$norm]=true;
    }
}
check('unique people = 5', count($global) === 5);
check('entries (slots) = 9', $entries === 9);  // 2+2+2+1+2
check('pairs singles/doubles = 1 / 4', $singles===1 && $doubles===4);
$repeat = count(array_filter($global, fn($n)=>$n>1));
check('repeat players = 3 (ana,cris,eva)', $repeat === 3); // ana t1,t2,t3; cris t1,t2; eva t2,t3
check('reachable = 3 (ana,cris,eva)', count($reach) === 3);

// new vs returning, chronological.
$seen=[]; $growth=[];
foreach (['t1','t2','t3'] as $t) {
    $norms = array_keys($tournamentNorms[$t] ?? []);
    $new=0; foreach($norms as $n){ if(!isset($seen[$n])){ $new++; $seen[$n]=true; } }
    $growth[$t] = ['people'=>count($norms), 'new'=>$new, 'ret'=>count($norms)-$new];
}
check('t1: 4 people, 4 new, 0 ret', $growth['t1']===['people'=>4,'new'=>4,'ret'=>0]);
check('t2: 3 people, 1 new (eva), 2 ret', $growth['t2']===['people'=>3,'new'=>1,'ret'=>2]);
check('t3: 2 people, 0 new, 2 ret', $growth['t3']===['people'=>2,'new'=>0,'ret'=>2]);

// revenue (paid only).
$payments = [ // [status, centavos]
    ['paid',50000],['paid',50000],['unpaid',50000],['refunded',50000],['paid',30000],
];
$rev = array_sum(array_map(fn($p)=>$p[0]==='paid'?$p[1]:0, $payments));
$paidCount = count(array_filter($payments, fn($p)=>$p[0]==='paid'));
check('revenue = 130000 centavos ($1,300.00)', $rev === 130000);
check('paid count = 3', $paidCount === 3);

// play hours from durations (played only).
$matches = [ // [played, duration_min]
    [true,45],[true,60],[false,0],[true,75],
];
$mins = array_sum(array_map(fn($m)=>$m[0]?$m[1]:0, $matches));
check('play hours = round(180/60)=3', (int)round($mins/60) === 3);
check('avg match = round(180/3)=60', (int)round($mins/max(1,3)) === 60);

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
