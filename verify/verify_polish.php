<?php
/**
 * verify_polish.php — logic check for Phase 5 (no Laravel).
 *   php verify/verify_polish.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// --- reminder selection window (mirrors RemindJornadaDeadlines query) --------
// A jornada qualifies if: status abierta, has deadline, not reminded,
// now < deadline <= now+hours.
function qualifies(array $j, int $nowTs, int $hours): bool {
    if ($j['status'] !== 'abierta') return false;
    if ($j['deadline'] === null) return false;
    if ($j['reminded']) return false;
    $within = $nowTs + $hours*3600;
    return $j['deadline'] > $nowTs && $j['deadline'] <= $within;
}
$now = 1_000_000;
$in12h = $now + 12*3600;
$in48h = $now + 48*3600;
$past  = $now - 3600;
check('open, deadline in 12h, not reminded → remind', qualifies(['status'=>'abierta','deadline'=>$in12h,'reminded'=>false], $now, 24));
check('deadline in 48h (>24h) → skip', !qualifies(['status'=>'abierta','deadline'=>$in48h,'reminded'=>false], $now, 24));
check('already reminded → skip', !qualifies(['status'=>'abierta','deadline'=>$in12h,'reminded'=>true], $now, 24));
check('closed jornada → skip', !qualifies(['status'=>'cerrada','deadline'=>$in12h,'reminded'=>false], $now, 24));
check('no deadline → skip', !qualifies(['status'=>'abierta','deadline'=>null,'reminded'=>false], $now, 24));
check('deadline already passed → skip', !qualifies(['status'=>'abierta','deadline'=>$past,'reminded'=>false], $now, 24));

// only teams with a leader_email get mailed; jornada marked reminded regardless.
function mailTargets(array $teams): array {
    return array_values(array_filter($teams, fn($t)=>$t['active'] && !empty($t['email'])));
}
$teams = [
    ['active'=>true,'email'=>'a@x.mx'], ['active'=>true,'email'=>''],
    ['active'=>false,'email'=>'c@x.mx'], ['active'=>true,'email'=>'d@x.mx'],
];
check('mails only active teams with email', count(mailTargets($teams)) === 2);

// --- league stats aggregation ------------------------------------------------
// unique players dedup by normalized name across rosters.
function uniquePlayers(array $rosters): int {
    $norms = [];
    foreach ($rosters as $r) foreach ($r as $n) $norms[$n] = true;
    return count($norms);
}
check('unique players dedup across teams', uniquePlayers([['ana','bea'], ['ana','cris']]) === 3);

// matchups played + sets/games sums.
$matchups = [
    ['hs'=>2,'as'=>0,'hg'=>12,'ag'=>5,'rep'=>true],
    ['hs'=>null,'as'=>null,'hg'=>null,'ag'=>null,'rep'=>false], // not played
    ['hs'=>1,'as'=>2,'hg'=>9,'ag'=>13,'rep'=>true],
];
$played = array_filter($matchups, fn($m)=>$m['rep'] && $m['hs']!==null && $m['as']!==null);
$sets = array_sum(array_map(fn($m)=>$m['hs']+$m['as'], $played));
$games = array_sum(array_map(fn($m)=>$m['hg']+$m['ag'], $played));
check('matchups played counted', count($played) === 2);
check('sets summed (2+0 + 1+2 = 5)', $sets === 5);
check('games summed (17 + 22 = 39)', $games === 39);

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
