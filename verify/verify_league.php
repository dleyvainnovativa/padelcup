<?php
/**
 * verify_league.php — logic check for Phase 0 (no Laravel).
 *   php verify/verify_league.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// uniqueSlug — mirrors LeagueController::uniqueSlug (non-numeric guard + de-dup).
function slugify(string $s): string { $s=strtolower(trim($s)); $s=preg_replace('/[^a-z0-9]+/','-',$s); return trim($s,'-'); }
function uniqueSlug(string $src, array $existing, ?int $ignore=null, array $ids=[]): string {
    $base = slugify($src) ?: 'liga';
    if (ctype_digit($base)) $base = 'liga-'.$base;
    $slug=$base; $i=2;
    $taken=function($s) use($existing,$ignore,$ids){ foreach($existing as $k=>$e){ if($e===$s && ($ignore===null||($ids[$k]??null)!==$ignore)) return true; } return false; };
    while ($taken($slug)) $slug=$base.'-'.$i++;
    return $slug;
}
check("'Liga Regional' -> liga-regional", uniqueSlug('Liga Regional', []) === 'liga-regional');
check("numeric name '2026' -> liga-2026", uniqueSlug('2026', []) === 'liga-2026');
check("collision adds suffix", uniqueSlug('Copa', ['copa']) === 'copa-2');
check("update keeps own slug", uniqueSlug('Copa', ['copa'], 7, [7]) === 'copa');

// managedBy — owner or admin.
function managedBy(array $league, ?array $user): bool {
    if (!$user) return false;
    return $user['role']==='admin' || $league['manager_id']===$user['id'];
}
$league = ['manager_id'=>5];
check("owner manages", managedBy($league, ['id'=>5,'role'=>'manager']) === true);
check("admin manages any", managedBy($league, ['id'=>9,'role'=>'admin']) === true);
check("other manager blocked", managedBy($league, ['id'=>9,'role'=>'manager']) === false);
check("guest blocked", managedBy($league, null) === false);

// subdomain group guard — registered only when domain set.
function domainGroupRegistered(?string $domain): bool { return !empty($domain); }
check("no LEAGUE_DOMAIN -> group not registered", domainGroupRegistered('') === false);
check("LEAGUE_DOMAIN set -> group registered", domainGroupRegistered('liga.voleo.mx') === true);

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
