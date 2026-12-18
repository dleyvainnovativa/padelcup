<?php
require __DIR__.'/../app/Services/TeamRoundRobin/TeamRoundRobinPlanner.php';
use App\Services\TeamRoundRobin\TeamRoundRobinPlanner;
$pl = new TeamRoundRobinPlanner();
$fails = 0;
function ck($c,$l){ global $fails; echo ($c?"PASS ":"FAIL ").$l."\n"; if(!$c)$fails++; }

foreach ([[3,2,3],[4,2,3],[3,6,4],[5,3,8]] as [$T,$P,$M]) {
    $plan = $pl->plan($T,$P,$M);
    if ($plan['matches']===null) { ck(false, "plan T=$T P=$P M=$M generated"); continue; }

    // Simulate the draw service mapping: teamPairIds[t][slot] = synthetic pair id.
    $teamPairIds = [];
    $id = 100;
    for ($t=0;$t<$T;$t++) for ($s=0;$s<$P;$s++) $teamPairIds[$t][$s] = $id++;
    $teamOf = []; foreach ($teamPairIds as $t=>$slots) foreach ($slots as $pid) $teamOf[$pid]=$t;

    $perPair=[]; $seen=[]; $sameTeam=0;
    foreach ($plan['matches'] as [$a,$b]) {
        $pa=$teamPairIds[$a[0]][$a[1]]; $pb=$teamPairIds[$b[0]][$b[1]];
        if ($teamOf[$pa]===$teamOf[$pb]) $sameTeam++;
        $k = $pa<$pb ? "$pa-$pb" : "$pb-$pa";
        $seen[$k]=($seen[$k]??0)+1;
        $perPair[$pa]=($perPair[$pa]??0)+1; $perPair[$pb]=($perPair[$pb]??0)+1;
    }
    $allM = count(array_filter($perPair, fn($c)=>$c!==$M))===0 && count($perPair)===$T*$P;
    $noDup = count(array_filter($seen, fn($c)=>$c>1))===0;
    $cnt = count($plan['matches'])===$plan['total'];
    ck($allM && $noDup && $sameTeam===0 && $cnt,
       "mapping T=$T P=$P M=$M: eachPair=M:".($allM?'y':'n')." noDup:".($noDup?'y':'n')." noSameTeam:".($sameTeam===0?'y':'n')." total=$cnt");
}
echo "\n".($fails===0?"ALL GREEN":"$fails FAILURES")."\n";
exit($fails?1:0);
