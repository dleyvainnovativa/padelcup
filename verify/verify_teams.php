<?php
/**
 * verify_teams.php — logic check for Phase 1 (no Laravel).
 *   php verify/verify_teams.php
 */
$fail = 0;
function check(string $l, bool $ok): void { global $fail; echo ($ok?"  PASS  ":"  FAIL  ").$l.PHP_EOL; if(!$ok)$fail++; }

// normalize() stand-in (lower + strip accents + collapse spaces), as Player::normalize.
function normalize(string $n): string {
    $n = mb_strtolower(trim($n));
    $n = strtr($n, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n']);
    return preg_replace('/\s+/', ' ', $n);
}

// Simulated players table + roster.
$players = []; // id => [name, normalized]
$nextId = 1;
$roster = []; // set of player ids on the team

function addPlayer(string $name, array &$players, int &$nextId, array &$roster): int {
    $norm = normalize($name);
    $found = null;
    foreach ($players as $id => $p) if ($p['normalized'] === $norm) { $found = $id; break; }
    if ($found === null) { $found = $nextId++; $players[$found] = ['name'=>$name, 'normalized'=>$norm]; }
    $roster[$found] = true; // syncWithoutDetaching → idempotent
    return $found;
}

$a = addPlayer('José Pérez', $players, $nextId, $roster);
$b = addPlayer('jose  perez', $players, $nextId, $roster); // same normalized → same player
check('dedupe: equivalent names map to one player', $a === $b && count($players) === 1);
check('roster has one entry after duplicate add', count($roster) === 1);

$c = addPlayer('Ana Ruiz', $players, $nextId, $roster);
check('distinct player added', $c !== $a && count($players) === 2 && count($roster) === 2);

// remove = detach
unset($roster[$a]);
check('remove detaches from roster, player record stays', !isset($roster[$a]) && count($players) === 2 && count($roster) === 1);

// token rotation: old token no longer resolves to the team.
function resolveTeam(string $token, array $teams): ?int {
    foreach ($teams as $id => $t) if ($t['token'] === $token && $t['active']) return $id;
    return null;
}
$teams = [ 7 => ['token'=>'OLD', 'active'=>true] ];
check('valid token resolves team', resolveTeam('OLD', $teams) === 7);
$teams[7]['token'] = 'NEW'; // regenerate
check('rotated: old token no longer resolves', resolveTeam('OLD', $teams) === null);
check('rotated: new token resolves', resolveTeam('NEW', $teams) === 7);
$teams[7]['active'] = false;
check('inactive team: token does not resolve', resolveTeam('NEW', $teams) === null);

// leader session scoping: current team valid only if team+league active.
function currentTeam(?int $sessionTeamId, array $teams, array $leagues): ?int {
    if (!$sessionTeamId || !isset($teams[$sessionTeamId])) return null;
    $t = $teams[$sessionTeamId];
    if (!$t['active'] || empty($leagues[$t['league']]['active'])) return null;
    return $sessionTeamId;
}
$teams2 = [ 3 => ['active'=>true, 'league'=>1] ];
$leagues = [ 1 => ['active'=>true] ];
check('session resolves active team in active league', currentTeam(3, $teams2, $leagues) === 3);
check('no session → null', currentTeam(null, $teams2, $leagues) === null);
$leagues[1]['active'] = false;
check('inactive league → session team null', currentTeam(3, $teams2, $leagues) === null);

echo "\n".($fail===0?"ALL CHECKS PASSED":"$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0?0:1);
