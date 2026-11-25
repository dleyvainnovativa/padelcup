<?php
require __DIR__ . '/../app/Services/Tournament/GroupSeparationSeeder.php';
use App\Services\Tournament\GroupSeparationSeeder;
$seeder = new GroupSeparationSeeder();
$pass=0; $fail=0;

function seedOrder($size){ $o=[1,2]; while(count($o)<$size){$n=count($o)*2;$x=[];foreach($o as $s){$x[]=$s;$x[]=$n+1-$s;}$o=$x;} return $o; }
function naive($size,$lg){ $order=seedOrder($size); $labels=array_keys($lg); $by=[]; foreach($order as $pos=>$sn){ if($sn-1<count($labels)) $by[$pos]=$lg[$labels[$sn-1]]; } return $by; }
function coll($size,$by){ $g=fn($p)=>$by[$p]??null; $r1=0; for($p=0;$p<$size;$p+=2){ if($g($p)!==null&&$g($p+1)!==null&&$g($p)===$g($p+1))$r1++; } $r2=0; for($b=0;$b<$size;$b+=4){ foreach([$g($b),$g($b+1)] as $x){ if($x===null)continue; foreach([$g($b+2),$g($b+3)] as $y){ if($y!==null&&$x===$y)$r2++; } } } return [$r1,$r2]; }
function apply($by,$arr){ $o=[]; foreach($arr as $fp=>$op){ if(isset($by[$op]))$o[$fp]=$by[$op]; } return $o; }

// Brute-force the true lexicographic optimum (r1 then r2) over all permutations
// of the occupant groups across the non-bye positions.
function bruteMin($size,$by){
    $positions=array_keys($by); $groups=array_values($by);
    $best=[PHP_INT_MAX,PHP_INT_MAX];
    $perm=range(0,count($groups)-1);
    $heap=function(&$a,$k,$cb) use (&$heap){ if($k===1){$cb($a);return;} for($i=0;$i<$k;$i++){ $heap($a,$k-1,$cb); if($k%2===0){[$a[$i],$a[$k-1]]=[$a[$k-1],$a[$i]];} else {[$a[0],$a[$k-1]]=[$a[$k-1],$a[0]];} } };
    $heap($perm,count($perm),function($p) use (&$best,$positions,$groups,$size){
        $by=[]; foreach($positions as $idx=>$pos){ $by[$pos]=$groups[$p[$idx]]; }
        [$r1,$r2]=coll($size,$by);
        if($r1<$best[0] || ($r1===$best[0]&&$r2<$best[1])) $best=[$r1,$r2];
    });
    return $best;
}

function check($name,$seeder,$size,$lg){
    global $pass,$fail;
    $by=naive($size,$lg); [$r1b,$r2b]=coll($size,$by);
    $res=$seeder->separate($size,$by); $after=apply($by,$res['arrangement']); [$r1a,$r2a]=coll($size,$after);
    $okPerm=(array_count_values(array_values($by))==array_count_values(array_values($after)));
    [$optR1,$optR2]=bruteMin($size,$by);
    $optimal=($r1a===$optR1 && $r2a===$optR2);
    $selfConsistent=($r1a===$res['r1_after'] && $r2a===$res['r2_after']);
    $good=$okPerm && $optimal && $selfConsistent;
    printf("%-40s before(%d,%d) greedy(%d,%d) optimum(%d,%d) moves=%d %s\n",
        $name,$r1b,$r2b,$r1a,$r2a,$optR1,$optR2,$res['moves'],$good?'PASS':'FAIL');
    $good?$pass++:$fail++;
}

check("5g+3extra (Daniel: C1 vs C-extra)",$seeder,8,['A1'=>'A','B1'=>'B','C1'=>'C','D1'=>'D','E1'=>'E','Q1'=>'C','Q2'=>'A','Q3'=>'B']);
check("4g x2 advance",$seeder,8,['A1'=>'A','B1'=>'B','C1'=>'C','D1'=>'D','A2'=>'A','B2'=>'B','C2'=>'C','D2'=>'D']);
check("2g x4 (unavoidable)",$seeder,8,['A1'=>'A','B1'=>'B','A2'=>'A','B2'=>'B','A3'=>'A','B3'=>'B','A4'=>'A','B4'=>'B']);
check("3g, extras from A and B",$seeder,8,['A1'=>'A','B1'=>'B','C1'=>'C','A2'=>'A','B2'=>'B','C2'=>'C','Q1'=>'A','Q2'=>'B']);
check("size4: 2g x2",$seeder,4,['A1'=>'A','B1'=>'B','A2'=>'A','B2'=>'B']);
check("5 qualifiers in size 8 (byes)",$seeder,8,['A1'=>'A','B1'=>'B','C1'=>'C','Q1'=>'A','Q2'=>'B']);
check("6g+2extra size8",$seeder,8,['A1'=>'A','B1'=>'B','C1'=>'C','D1'=>'D','E1'=>'E','F1'=>'F','Q1'=>'A','Q2'=>'A']);
check("8 groups winners only (clean)",$seeder,8,['A1'=>'A','B1'=>'B','C1'=>'C','D1'=>'D','E1'=>'E','F1'=>'F','G1'=>'G','H1'=>'H']);

echo "\n$pass passed, $fail failed\n";
