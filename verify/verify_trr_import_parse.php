<?php
// Stub Illuminate\Support\Str::ascii so parse() runs without the framework.
namespace Illuminate\Support { class Str { public static function ascii($s){ $r=@iconv('UTF-8','ASCII//TRANSLIT//IGNORE',(string)$s); return $r===false?(string)$s:$r; } } }
namespace { 
require __DIR__.'/../app/Services/TeamRoundRobin/TournamentTeamImportService.php';
use App\Services\TeamRoundRobin\TournamentTeamImportService;
$svc = new TournamentTeamImportService();
$fails = 0;
function ck($c,$l){ global $fails; echo ($c?"PASS ":"FAIL ").$l."\n"; if(!$c)$fails++; }

// accented headers + leader truthy variants
$csv = "jugador,equipo,categoría,email,teléfono,líder\n".
       "Ana Pérez,Veracruz,1ra Fuerza,ana@x.com,229,sí\n".
       "Luis Soto,Veracruz,1ra Fuerza,,,\n".
       "María Ruiz,Xalapa,2da Fuerza,,,SI\n";
$p = $svc->parse($csv);
ck($p['total']===3 && !$p['errors'], "3 rows, accented headers mapped");
ck($p['rows'][0]['leader']===true && $p['rows'][1]['leader']===false, "leader flag: 'sí'=true, blank=false");
ck($p['rows'][2]['leader']===true, "leader flag: 'SI'=true (accent/case tolerant)");
ck($p['rows'][0]['category']==='1ra Fuerza' && $p['rows'][0]['team']==='Veracruz', "team/category parsed");

// missing required column
$p2 = $svc->parse("jugador,email\nAna,a@x.com");
ck(!empty($p2['errors']) && $p2['total']===0, "missing equipo/categoría -> error");

// row-level: missing fields skipped with per-line errors
$p3 = $svc->parse("jugador,equipo,categoria\n,Vera,1ra\nAna,,1ra\nLuis,Vera,1ra");
ck($p3['total']===1 && count($p3['errors'])===2, "bad rows skipped with per-line errors");

// English/alias headers
$p4 = $svc->parse("player,team,category\nAna,Vera,1ra");
ck($p4['total']===1, "english alias headers accepted");

echo "\n".($fails===0?"ALL GREEN":"$fails FAILURES")."\n";
exit($fails?1:0);
}
