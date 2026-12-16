<?php
/**
 * verify_jornadas.php — logic check for Phase 2 (no Laravel).
 *   php verify/verify_jornadas.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// --- jornada days() (inclusive range) ---------------------------------------
function days(string $start, string $end): array {
    $out = []; $d = new DateTime($start); $e = new DateTime($end);
    while ($d <= $e) { $out[] = $d->format('Y-m-d'); $d->modify('+1 day'); }
    return $out;
}
check('days inclusive 3-day window', days('2026-06-01','2026-06-03') === ['2026-06-01','2026-06-02','2026-06-03']);
check('single-day window', days('2026-06-01','2026-06-01') === ['2026-06-01']);

// --- availability save rule (off / window / delete) -------------------------
// returns ['op'=>'upsert'|'delete', 'row'=>?] mirroring saveAvailability.
function availRule(array $cell): array {
    $off = !empty($cell['off']);
    $from = preg_match('/^\d{1,2}:\d{2}$/', trim($cell['from'] ?? '')) ? $cell['from'] : null;
    $until = preg_match('/^\d{1,2}:\d{2}$/', trim($cell['until'] ?? '')) ? $cell['until'] : null;
    if ($off) return ['op'=>'upsert','row'=>['unavailable'=>true,'earliest'=>null,'latest'=>null]];
    if ($from !== null) return ['op'=>'upsert','row'=>['unavailable'=>false,'earliest'=>$from,'latest'=>$until]];
    return ['op'=>'delete'];
}
check('off → unavailable row', availRule(['off'=>'1'])['row']['unavailable'] === true);
check('from set → window row', availRule(['from'=>'18:00','until'=>'22:00'])['row'] === ['unavailable'=>false,'earliest'=>'18:00','latest'=>'22:00']);
check('from set, no until → open-ended', availRule(['from'=>'19:00'])['row']['latest'] === null);
check('empty cell → delete (unrestricted)', availRule([])['op'] === 'delete');
check('garbage time ignored → delete', availRule(['from'=>'abc'])['op'] === 'delete');

// --- windowsFor shape --------------------------------------------------------
function windowRow(array $r): array {
    if ($r['unavailable']) return ['from'=>null,'until'=>null,'off'=>true];
    return ['from'=>$r['earliest'], 'until'=>$r['latest'], 'off'=>false];
}
check('windowsFor off row', windowRow(['unavailable'=>true,'earliest'=>null,'latest'=>null]) === ['from'=>null,'until'=>null,'off'=>true]);
check('windowsFor window row', windowRow(['unavailable'=>false,'earliest'=>'18:00','latest'=>null]) === ['from'=>'18:00','until'=>null,'off'=>false]);

// --- pair validation ---------------------------------------------------------
function addPair(?int $p1, ?int $p2, array $roster, array $taken): ?string {
    if (!$p1) return 'Selecciona al menos un jugador.';
    if ($p2 && $p1 === $p2) return 'Dos jugadores distintos.';
    foreach (array_filter([$p1,$p2]) as $pid) if (!in_array($pid,$roster,true)) return 'Deben estar en el roster.';
    foreach (array_filter([$p1,$p2]) as $pid) if (in_array($pid,$taken,true)) return 'Ya está en otra pareja.';
    return null; // ok
}
$roster = [1,2,3,4];
check('valid pair ok', addPair(1,2,$roster,[]) === null);
check('singles ok (p2 null)', addPair(3,null,$roster,[]) === null);
check('same player twice rejected', addPair(1,1,$roster,[]) !== null);
check('non-roster rejected', addPair(1,9,$roster,[]) !== null);
check('already-paired player rejected', addPair(2,4,$roster,[2]) !== null);

// --- status gating -----------------------------------------------------------
$canEdit = fn(string $status) => $status === 'abierta';
check('leader can edit only when abierta', $canEdit('abierta') && !$canEdit('cerrada') && !$canEdit('calendarizada'));

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
