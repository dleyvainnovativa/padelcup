<?php
/**
 * verify_circuits.php — logic check for circuits (seasons) — no Laravel.
 * Mirrors the three non-obvious decisions:
 *   1) CircuitController::uniqueSlug  (non-numeric guard + de-dup)
 *   2) Circuit::defaultSeason         (flagged → newest active → newest)
 *   3) PublicCircuitController::showCircuit season resolution
 *      (?temporada if active → default → first active)
 *
 *   php verify/verify_circuits.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// 1) slug ---------------------------------------------------------------------
function slugify(string $s): string { // tiny Str::slug stand-in
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/','-',$s);
    return trim($s,'-');
}
function uniqueSlug(string $source, array $existing, ?int $ignoreId=null, array $ids=[]): string {
    $base = slugify($source) ?: 'circuito';
    if (ctype_digit($base)) $base = 'c-'.$base;
    $slug = $base; $i = 2;
    $taken = function($s) use ($existing,$ignoreId,$ids){
        foreach ($existing as $idx=>$e){ if ($e===$s && ($ignoreId===null || ($ids[$idx]??null)!==$ignoreId)) return true; } return false;
    };
    while ($taken($slug)) { $slug = $base.'-'.$i++; }
    return $slug;
}
check("slug 'Circuito AVP' -> circuito-avp", uniqueSlug('Circuito AVP', []) === 'circuito-avp');
check("numeric name '2026' -> c-2026 (never numeric)", uniqueSlug('2026', []) === 'c-2026');
check("collision adds suffix", uniqueSlug('Copa', ['copa']) === 'copa-2');
check("update keeps own slug (ignoreId)", uniqueSlug('Copa', ['copa'], 7, [7]) === 'copa');

// 2) defaultSeason ------------------------------------------------------------
// season = [id, active, default]; seasons already ordered default-desc,id-desc.
function defaultSeason(array $seasons): ?array {
    $order = $seasons;
    usort($order, fn($a,$b)=> [$b['default']?1:0,$b['id']] <=> [$a['default']?1:0,$a['id']]);
    foreach ($order as $s) if ($s['default']) return $s;
    foreach ($order as $s) if ($s['active']) return $s;
    return $order[0] ?? null;
}
$S = [
    ['id'=>10,'active'=>true,'default'=>false],
    ['id'=>11,'active'=>true,'default'=>true],
    ['id'=>12,'active'=>true,'default'=>false],
];
check("flagged season wins", defaultSeason($S)['id'] === 11);
$S2 = [['id'=>10,'active'=>false,'default'=>false],['id'=>12,'active'=>true,'default'=>false],['id'=>11,'active'=>true,'default'=>false]];
check("no flag -> newest ACTIVE (id 12)", defaultSeason($S2)['id'] === 12);
$S3 = [['id'=>5,'active'=>false,'default'=>false],['id'=>9,'active'=>false,'default'=>false]];
check("none active -> newest (id 9)", defaultSeason($S3)['id'] === 9);

// 3) public season resolution -------------------------------------------------
// active seasons only; requested id honored if active, else default, else first.
function resolve(array $activeSeasons, ?array $default, int $requested): array {
    $byId = [];
    foreach ($activeSeasons as $s) $byId[$s['id']] = $s;
    $cur = $byId[$requested] ?? $default ?? $activeSeasons[0];
    if (!isset($byId[$cur['id']])) $cur = $activeSeasons[0]; // clamp to active
    return $cur;
}
$active = [['id'=>11,'active'=>true,'default'=>true],['id'=>12,'active'=>true,'default'=>false]];
$def = defaultSeason($S);
check("?temporada=12 (active) honored", resolve($active,$def,12)['id'] === 12);
check("?temporada=0 -> default (11)", resolve($active,$def,0)['id'] === 11);
check("?temporada=999 (unknown) -> default (11)", resolve($active,$def,999)['id'] === 11);
$inactiveDefault = ['id'=>7,'active'=>false,'default'=>true];
check("inactive default clamped to first active", resolve($active,$inactiveDefault,0)['id'] === 11);

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
