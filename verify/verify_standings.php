<?php
/**
 * verify_standings.php — logic check for Phase 4 (no Laravel).
 *   php verify/verify_standings.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// winnerSide: sets then games.
function winner(array $m): ?string {
    if (($m['hs'] ?? null) === null || ($m['as'] ?? null) === null) return null;
    if ($m['hs'] > $m['as']) return 'home';
    if ($m['as'] > $m['hs']) return 'away';
    $hg = $m['hg'] ?? 0; $ag = $m['ag'] ?? 0;
    if ($hg > $ag) return 'home';
    if ($ag > $hg) return 'away';
    return 'draw';
}
check('sets decide (2-0 → home)', winner(['hs'=>2,'as'=>0]) === 'home');
check('sets decide (1-2 → away)', winner(['hs'=>1,'as'=>2]) === 'away');
check('equal sets → games decide', winner(['hs'=>1,'as'=>1,'hg'=>7,'ag'=>5]) === 'home');
check('no result → null', winner([]) === null);

// standings: WIN=3 DRAW=1 LOSS=0; fixture result from matchup wins.
const WIN=3, DRAW=1, LOSS=0;
function applyFixture(array &$row, int $own, int $opp, int $sf, int $sa): void {
    $row['P']++; $row['dw']+=$own; $row['dl']+=$opp; $row['sf']+=$sf; $row['sa']+=$sa;
    if ($own>$opp){ $row['W']++; $row['pts']+=WIN; }
    elseif ($own<$opp){ $row['L']++; $row['pts']+=LOSS; }
    else { $row['D']++; $row['pts']+=DRAW; }
}
function blank(string $n): array { return ['name'=>$n,'P'=>0,'W'=>0,'D'=>0,'L'=>0,'dw'=>0,'dl'=>0,'sf'=>0,'sa'=>0,'pts'=>0]; }

// Fixture A(home) vs B(away): A wins 2 matchups, B wins 1.
$A=blank('A'); $B=blank('B');
$ms=[ ['hs'=>2,'as'=>0], ['hs'=>2,'as'=>1], ['hs'=>0,'as'=>2] ];
$hw=$aw=$sf=$sa=0;
foreach($ms as $m){ $w=winner($m); if($w==='home')$hw++; elseif($w==='away')$aw++; $sf+=$m['hs']; $sa+=$m['as']; }
applyFixture($A,$hw,$aw,$sf,$sa); applyFixture($B,$aw,$hw,$sa,$sf);
check('A won fixture (2-1 duelos) → 3 pts', $A['pts']===3 && $A['W']===1);
check('B lost fixture → 0 pts', $B['pts']===0 && $B['L']===1);
check('duelos counted (A 2-1, B 1-2)', $A['dw']===2 && $A['dl']===1 && $B['dw']===1 && $B['dl']===2);
check('sets mirrored', $A['sf']===$B['sa'] && $A['sa']===$B['sf']);

// Draw fixture (1-1 duelos) → 1 pt each.
$C=blank('C'); $D=blank('D');
$ms2=[ ['hs'=>2,'as'=>0], ['hs'=>0,'as'=>2] ];
$hw=$aw=$sf=$sa=0;
foreach($ms2 as $m){ $w=winner($m); if($w==='home')$hw++; elseif($w==='away')$aw++; $sf+=$m['hs']; $sa+=$m['as']; }
applyFixture($C,$hw,$aw,$sf,$sa); applyFixture($D,$aw,$hw,$sa,$sf);
check('draw → 1 pt each', $C['pts']===1 && $D['pts']===1 && $C['D']===1);

// sorting: pts desc, then W, then duelo diff, then set diff.
$rows=[ ['name'=>'X','pts'=>3,'W'=>1,'dw'=>2,'dl'=>1,'sf'=>4,'sa'=>3],
        ['name'=>'Y','pts'=>3,'W'=>1,'dw'=>3,'dl'=>0,'sf'=>6,'sa'=>1],
        ['name'=>'Z','pts'=>1,'W'=>0,'dw'=>1,'dl'=>1,'sf'=>2,'sa'=>2] ];
usort($rows, fn($a,$b)=>[$b['pts'],$b['W'],$b['dw']-$b['dl'],$b['sf']-$b['sa'],$a['name']]
                   <=> [$a['pts'],$a['W'],$a['dw']-$a['dl'],$a['sf']-$a['sa'],$b['name']]);
check('tiebreak: Y above X (better duelo diff)', $rows[0]['name']==='Y' && $rows[1]['name']==='X');
check('Z last (fewer pts)', $rows[2]['name']==='Z');

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
