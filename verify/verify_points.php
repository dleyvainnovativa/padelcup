<?php
namespace App\Models { class GameMatch {} class Tournament {} } // stubs: avoid autoload on use
namespace {
require __DIR__.'/../app/Services/TeamRoundRobin/PointWindowService.php';
use App\Services\TeamRoundRobin\PointWindowService as S;
$fails=0; function ck($c,$l){global $fails; echo ($c?"PASS ":"FAIL ").$l."\n"; if(!$c)$fails++;}

// Fri 08:00-12:00 => 1 ; Fri 12:00-23:00 => 2 (weekday 5 = Friday)
$win = [
  ['weekday'=>5,'starts_at'=>'08:00:00','ends_at'=>'12:00:00','points'=>1],
  ['weekday'=>5,'starts_at'=>'12:00:00','ends_at'=>'23:00:00','points'=>2],
];
ck(S::resolvePoints($win,5,'09:30:00')===1, "Fri 09:30 -> 1");
ck(S::resolvePoints($win,5,'12:00:00')===2, "Fri 12:00 -> 2 (half-open: end exclusive, start inclusive)");
ck(S::resolvePoints($win,5,'11:59:59')===1, "Fri 11:59:59 -> 1");
ck(S::resolvePoints($win,5,'23:00:00')===S::DEFAULT_POINTS, "Fri 23:00 -> default 1 (past last window)");
ck(S::resolvePoints($win,6,'09:30:00')===S::DEFAULT_POINTS, "Sat 09:30 -> default (no Sat window)");
ck(S::resolvePoints([],5,'09:30:00')===1, "no windows -> default 1");

// overlap (half-open): adjacent don't overlap, nested/partial do
ck(S::intervalsOverlap('08:00:00','12:00:00','12:00:00','23:00:00')===false, "adjacent 12:00 boundary: no overlap");
ck(S::intervalsOverlap('08:00:00','12:00:00','11:00:00','13:00:00')===true, "partial overlap");
ck(S::intervalsOverlap('08:00:00','23:00:00','10:00:00','11:00:00')===true, "nested overlap");
ck(S::intervalsOverlap('08:00:00','10:00:00','10:00:00','12:00:00')===false, "back-to-back: no overlap");

echo "\n".($fails===0?"ALL GREEN":"$fails FAILURES")."\n"; exit($fails?1:0);
}
