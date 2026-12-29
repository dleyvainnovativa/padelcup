<?php
// Phase 3b logic check. The import service depends on Illuminate (Str, Eloquent)
// so it can't run standalone; here we prove the pure algorithmic pieces it uses:
// the eligibility-cell parser, the per-category config-apply gate (must agree
// with TeamPlayerPlanner), and the points->tier id mapping. Integration (parse/
// preview/commit) is click-tested by Daniel.
require __DIR__ . '/../app/Services/TeamRoundRobin/TeamPlayerPlanner.php';
use App\Services\TeamRoundRobin\TeamPlayerPlanner;

$p = new TeamPlayerPlanner();
$fails = 0; $checks = 0;
function ok($l){ global $checks; $checks++; echo "  OK  $l\n"; }
function bad($l,$w){ global $fails,$checks; $checks++; $fails++; echo "  FAIL $l — $w\n"; }

// ---- port of TournamentTeamImportService::parseEligibility ----
function parseEligibility(string $v): ?array {
    $v = trim($v);
    if ($v === '') return null;
    $parts = preg_split('/[;\/|\s]+/', $v, -1, PREG_SPLIT_NO_EMPTY);
    $vals = [];
    foreach ($parts as $pp) if (is_numeric($pp)) $vals[] = (int) $pp;
    $vals = array_values(array_unique($vals));
    return empty($vals) ? null : $vals;
}

echo "=== 1. eligibility cell parser ===\n";
parseEligibility('') === null ? ok("'' -> null (all tiers)") : bad("empty", "not null");
parseEligibility('2;3') === [2,3] ? ok("'2;3' -> [2,3]") : bad("2;3", json_encode(parseEligibility('2;3')));
parseEligibility('2 / 3 5') === [2,3,5] ? ok("'2 / 3 5' -> [2,3,5]") : bad("mixed seps", json_encode(parseEligibility('2 / 3 5')));
parseEligibility('3;3') === [3] ? ok("'3;3' -> [3] (dedup)") : bad("dedup", json_encode(parseEligibility('3;3')));
parseEligibility('abc') === null ? ok("'abc' -> null (no numbers)") : bad("non-numeric", json_encode(parseEligibility('abc')));

// ---- port of applyCategoryConfig gate ----
function applyGate(TeamPlayerPlanner $p, int $J, array $tiersIn, int $T): ?bool {
    $pointVals = array_map(fn($t)=>$t['points'], $tiersIn);
    if (count($pointVals) !== count(array_unique($pointVals))) return false;
    if ($J < 2 && empty($tiersIn)) return null;
    if ($J < 2 || empty($tiersIn) || $T < 2) return false;
    return $p->validate(['T'=>$T,'J'=>$J,'tiers'=>$tiersIn])['valid'] ? true : false;
}

echo "\n=== 2. category config-apply gate agrees with planner ===\n";
$tiers = [['points'=>1,'count'=>3],['points'=>2,'count'=>2],['points'=>3,'count'=>1]];
applyGate($p, 4, $tiers, 3) === true  ? ok("J=4 T=3 valid schedule -> applied") : bad("valid apply", "not true");
applyGate($p, 0, [], 3)     === null  ? ok("nothing submitted -> null (leave as-is)") : bad("empty", "not null");
applyGate($p, 3, [['points'=>1,'count'=>1]], 3) === false ? ok("J=3 c=1 (odd) -> invalid") : bad("odd", "not false");
applyGate($p, 4, [['points'=>1,'count'=>3],['points'=>1,'count'=>2]], 3) === false ? ok("duplicate point value -> invalid") : bad("dup points", "not false");
applyGate($p, 4, $tiers, 1) === false ? ok("T<2 -> invalid") : bad("T<2", "not false");

// ---- port of the points->tier id mapping (commit) ----
function mapElig(array $categoryTiers, array $eligValues): array {
    // categoryTiers: [tier_id => points]; eligValues: int[] point values.
    $ids = [];
    foreach ($categoryTiers as $id => $points) {
        if (in_array($points, $eligValues, true)) $ids[] = $id;
    }
    sort($ids);
    return $ids;
}

echo "\n=== 3. points -> tier id mapping ===\n";
$catTiers = [10 => 1, 11 => 2, 12 => 3]; // id => points
mapElig($catTiers, [2,3]) === [11,12] ? ok("elig [2,3] -> tier ids [11,12]") : bad("map 2,3", json_encode(mapElig($catTiers,[2,3])));
mapElig($catTiers, [5])   === []      ? ok("elig [5] (no such tier) -> [] (ignored)") : bad("map 5", json_encode(mapElig($catTiers,[5])));
mapElig($catTiers, [1,2,3]) === [10,11,12] ? ok("elig all -> all tier ids") : bad("map all", json_encode(mapElig($catTiers,[1,2,3])));

echo "\n";
echo ($fails === 0) ? "ALL GREEN - $checks checks\n" : "$fails of $checks FAILED\n";
exit($fails === 0 ? 0 : 1);
