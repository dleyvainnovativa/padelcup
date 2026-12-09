<?php
/**
 * verify_info.php — logic check for per-season info (no Laravel).
 * Mirrors RankingInfoController normalization + partner add/delete.
 *   php verify/verify_info.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// rules normalization: drop rows empty in BOTH fields; keep order & partials.
function normRules(array $in): array {
    return array_values(array_filter(array_map(fn($r)=>[
        'title'=>trim($r['title']??''), 'body'=>trim($r['body']??'')
    ], $in), fn($r)=>$r['title']!==''||$r['body']!==''));
}
$rules = normRules([
    ['title'=>'Elegibilidad','body'=>'Mayores de 18'],
    ['title'=>'','body'=>''],                 // dropped
    ['title'=>'Formato','body'=>''],          // kept (partial)
]);
check('rules: empty row dropped, partial kept', count($rules)===2 && $rules[1]['title']==='Formato');

// calendar normalization: status whitelist; drop rows without name.
function normCal(array $in): array {
    return array_values(array_filter(array_map(fn($c)=>[
        'name'=>trim($c['name']??''),
        'date'=>trim($c['date']??''),
        'venue'=>trim($c['venue']??''),
        'status'=>in_array($c['status']??'',['proximo','en_curso','finalizado'],true)?$c['status']:'',
        'url'=>trim($c['url']??''),
    ], $in), fn($c)=>$c['name']!==''));
}
$cal = normCal([
    ['name'=>'Etapa 1','date'=>'12-14 mar','venue'=>'Xalapa','status'=>'proximo','url'=>''],
    ['name'=>'','date'=>'x','venue'=>'','status'=>'','url'=>''],   // dropped (no name)
    ['name'=>'Etapa 2','date'=>'','venue'=>'','status'=>'HACK','url'=>''], // status cleared
]);
check('calendar: nameless row dropped', count($cal)===2);
check('calendar: valid status kept', $cal[0]['status']==='proximo');
check('calendar: invalid status cleared', $cal[1]['status']==='');

// partners add/delete by index + reindex.
function addPartner(array $list, array $p): array { $list[]=$p; return $list; }
function delPartner(array $list, int $i): array {
    if (array_key_exists($i,$list)) { unset($list[$i]); $list=array_values($list); }
    return $list;
}
$P = [];
$P = addPartner($P, ['name'=>'A','tier'=>null,'url'=>null,'logo_path'=>null]);
$P = addPartner($P, ['name'=>'B','tier'=>'Oficial','url'=>'https://b','logo_path'=>'partner-logos/b.png']);
$P = addPartner($P, ['name'=>'C','tier'=>null,'url'=>null,'logo_path'=>null]);
check('partners: three added', count($P)===3);
$P = delPartner($P, 1); // remove B
check('partners: delete middle reindexes', count($P)===2 && $P[0]['name']==='A' && $P[1]['name']==='C');
$before = $P;
$P = delPartner($P, 9); // out of range
check('partners: out-of-range delete is a no-op', $P===$before);

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
