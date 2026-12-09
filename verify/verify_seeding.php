<?php
/**
 * verify_seeding.php — logic check for "Sembrar por ranking" (group phase).
 *
 * Standalone (no Laravel). It mirrors the two algorithms shipped in
 * GroupGenerationService (assignSeeded + seedHeads) on a fixed dataset and
 * asserts the expected placements, so the seeding math can be reviewed without
 * a database. The DB wiring (routes, controller, persistence) still needs a
 * click-test in the app — see _README.md.
 *
 *   php verify/verify_seeding.php
 */

$fail = 0;
function check(string $label, bool $ok): void {
    global $fail;
    echo ($ok ? "  PASS  " : "  FAIL  ") . $label . PHP_EOL;
    if (! $ok) $fail++;
}

// ── Sample ranking: normalized_name => points ───────────────────────────────
$points = [
    'ana'=>100, 'bea'=>90, 'cris'=>80, 'dani'=>70, 'eva'=>60, 'fer'=>50,
    'gil'=>40, 'hugo'=>30, 'ivan'=>20, 'juan'=>10, // 'nora','otto' unranked => 0
];
// Pairs: id => [playerA, playerB]
$pairs = [
    1=>['ana','bea'],   // 190  strongest
    2=>['cris','dani'], // 150
    3=>['eva','fer'],   // 110
    4=>['gil','hugo'],  // 70
    5=>['ivan','juan'], // 30
    6=>['nora','otto'], // 0    both unranked
];

$strength = function(int $id) use ($pairs, $points): int {
    [$a,$b] = $pairs[$id];
    return ($points[$a] ?? 0) + ($points[$b] ?? 0);
};

echo "Pair strengths (sum of both partners; unranked player = 0):\n";
foreach ($pairs as $id=>$pl) echo "  pair $id ({$pl[0]}+{$pl[1]}) = ".$strength($id)."\n";

// strength assertions
check('pair 1 strength = 190 (100+90)', $strength(1)===190);
check('pair 6 strength = 0 (both unranked)', $strength(6)===0);
check('ranking order is 1,2,3,4,5,6', (function() use ($pairs,$strength){
    $ids = array_keys($pairs);
    usort($ids, fn($a,$b)=>[$strength($b),-$b] <=> [$strength($a),-$a]);
    return $ids === [1,2,3,4,5,6];
})());

// ── assignSeeded: serpentine into sizes, shared-player fallback ──────────────
// Mirrors GroupGenerationService::assignSeeded().
function assignSeeded(array $ids, array $sizes, callable $strength, callable $shares): array {
    $G = count($sizes);
    $groups = array_fill(0, $G, []);
    usort($ids, fn($a,$b)=>[$strength($b),-$b] <=> [$strength($a),-$a]);
    foreach (array_values($ids) as $idx=>$pid) {
        $pot  = intdiv($idx,$G);
        $slot = $idx % $G;
        $target = ($pot % 2===0) ? $slot : ($G-1-$slot);
        $cands = array_values(array_filter(range(0,$G-1), fn($i)=>count($groups[$i])<$sizes[$i]));
        usort($cands, fn($a,$b)=>
            [($a===$target?0:1),count($groups[$a]),abs($a-$target)]
            <=> [($b===$target?0:1),count($groups[$b]),abs($b-$target)]);
        $placed=false;
        foreach ($cands as $i){ if(!$shares($groups[$i],$pid)){ $groups[$i][]=$pid; $placed=true; break; } }
        if(!$placed && $cands){ $groups[$cands[0]][]=$pid; }
    }
    return $groups;
}
$noShare = fn(array $g, int $pid)=>false; // sample has no shared players
// 6 pairs, two groups of 3 (sizes [3,3]):
$g = assignSeeded(array_keys($pairs), [3,3], $strength, $noShare);
echo "\nFull seed into 2 groups of 3: A=[".implode(',',$g[0])."] B=[".implode(',',$g[1])."]\n";
check('head of A is strongest (pair 1)', $g[0][0]===1);
check('head of B is 2nd strongest (pair 2)', $g[1][0]===2);
check('serpentine: pair 3->B, pair 4->A (snake back)', in_array(3,$g[1]) && in_array(4,$g[0]));
check('all 6 pairs placed exactly once', count($g[0])+count($g[1])===6
    && count(array_unique(array_merge($g[0],$g[1])))===6);

// shared-player fallback: force pairs 1 & 2 to "share" so they can't co-locate
$sharesTest = fn(array $grp, int $pid)=> ($pid===2 && in_array(1,$grp)) || ($pid===1 && in_array(2,$grp));
$g2 = assignSeeded([1,2], [2,2], $strength, $sharesTest);
check('shared-player: pairs 1 & 2 land in different groups', $g2[0]!==$g2[1] && (($g2[0]===[1]&&$g2[1]===[2])||($g2[0]===[2]&&$g2[1]===[1])));

// ── seedHeads: top-N to front, everyone else stays put ──────────────────────
// Mirrors GroupGenerationService::seedHeads().
function seedHeads(array $members, array $allIds, int $G, callable $strength): array {
    $cab = $allIds;
    usort($cab, fn($a,$b)=>[$strength($b),-$b] <=> [$strength($a),-$a]);
    $cab = array_slice($cab, 0, $G);
    foreach ($cab as $cid) foreach ($members as $gi=>$ids)
        $members[$gi] = array_values(array_filter($ids, fn($x)=>$x!==$cid));
    foreach ($cab as $gi=>$cid) array_unshift($members[$gi], $cid);
    return $members;
}
// Manager's current manual arrangement (NOT by ranking): heads should reorder
// without moving non-heads across groups.
$manual = [ 0=>[4,1,5], 1=>[6,2,3] ]; // A=[4,1,5] B=[6,2,3]
$after  = seedHeads($manual, array_keys($pairs), 2, $strength);
echo "\nHeads seed. before: A=[".implode(',',$manual[0])."] B=[".implode(',',$manual[1])."]"
    ." -> after: A=[".implode(',',$after[0])."] B=[".implode(',',$after[1])."]\n";
check('cabeza of A is pair 1 (global #1)', $after[0][0]===1);
check('cabeza of B is pair 2 (global #2)', $after[1][0]===2);
check('A still holds its non-heads 4 & 5', in_array(4,$after[0]) && in_array(5,$after[0]));
check('B still holds its non-heads 6 & 3', in_array(6,$after[1]) && in_array(3,$after[1]));
// explicit cross-group stability: the set in each group is unchanged
$setA0=$manual[0]; sort($setA0); $setA1=$after[0]; sort($setA1);
$setB0=$manual[1]; sort($setB0); $setB1=$after[1]; sort($setB1);
check('group A membership unchanged (set equal)', $setA0===$setA1);
check('group B membership unchanged (set equal)', $setB0===$setB1);

echo "\n".($fail===0 ? "ALL CHECKS PASSED" : "$fail CHECK(S) FAILED").PHP_EOL;
exit($fail===0 ? 0 : 1);
