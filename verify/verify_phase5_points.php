<?php
// Phase 5 logic check. PointWindowService::resolvePoints / intervalsOverlap are
// pure statics (no DB/Carbon), so we call them directly; the freeze BRANCH
// (tier nominal by default, window when the flag is on) and the leaderboard
// accumulation are ported here and asserted.
require __DIR__ . '/../app/Services/TeamRoundRobin/PointWindowService.php';
use App\Services\TeamRoundRobin\PointWindowService;

$fails = 0; $checks = 0;
function ok($l){ global $checks; $checks++; echo "  OK  $l\n"; }
function bad($l,$w){ global $fails,$checks; $checks++; $fails++; echo "  FAIL $l — $w\n"; }

// Port of freezeForMatch's value branch.
function resolveValue(bool $fromWindows, ?int $tierPoints, array $windows, int $weekday, string $hms): int {
    if ($fromWindows) {
        return PointWindowService::resolvePoints($windows, $weekday, $hms);
    }
    return $tierPoints ?? PointWindowService::DEFAULT_POINTS;
}

echo "=== 1. default mode: value = tier nominal ===\n";
resolveValue(false, 3, [], 6, '10:00:00') === 3 ? ok("flag off, tier 3 -> 3") : bad("tier nominal", "wrong");
resolveValue(false, 1, [], 0, '09:00:00') === 1 ? ok("flag off, tier 1 -> 1") : bad("tier 1", "wrong");
resolveValue(false, null, [], 6, '10:00:00') === 1 ? ok("flag off, no tier -> DEFAULT 1") : bad("no tier", "wrong");

echo "\n=== 2. window mode: value from the time window ===\n";
$windows = [
    ['weekday'=>6,'starts_at'=>'08:00:00','ends_at'=>'12:00:00','points'=>3], // Sat AM
    ['weekday'=>6,'starts_at'=>'12:00:00','ends_at'=>'18:00:00','points'=>1], // Sat PM
];
resolveValue(true, 2, $windows, 6, '09:30:00') === 3 ? ok("Sat 09:30 -> 3 (overrides tier 2)") : bad("window AM", "wrong");
resolveValue(true, 2, $windows, 6, '14:00:00') === 1 ? ok("Sat 14:00 -> 1") : bad("window PM", "wrong");
resolveValue(true, 2, $windows, 0, '10:00:00') === 1 ? ok("Sun (no window) -> DEFAULT 1") : bad("window default", "wrong");
// boundary: end is exclusive
resolveValue(true, 9, $windows, 6, '12:00:00') === 1 ? ok("12:00 exact -> PM window (half-open)") : bad("boundary", "wrong");

echo "\n=== 3. window overlap test (for the Puntos CRUD) ===\n";
PointWindowService::intervalsOverlap('08:00:00','12:00:00','11:00:00','13:00:00') === true ? ok("08-12 overlaps 11-13") : bad("overlap", "wrong");
PointWindowService::intervalsOverlap('08:00:00','12:00:00','12:00:00','14:00:00') === false ? ok("08-12 vs 12-14 no overlap (touching)") : bad("touch", "wrong");

echo "\n=== 4. leaderboard: winner's team banks the match points ===\n";
// Port of TeamLeaderboardService tally's points line.
$matches = [
    ['winner'=>'A','pts'=>3], ['winner'=>'B','pts'=>1], ['winner'=>'A','pts'=>2], ['winner'=>'A','pts'=>1],
];
$teamPts = ['A'=>0,'B'=>0];
foreach ($matches as $m) { $teamPts[$m['winner']] += (int) ($m['pts'] ?? PointWindowService::DEFAULT_POINTS); }
($teamPts['A'] === 6 && $teamPts['B'] === 1) ? ok("A=6, B=1 from frozen team_points") : bad("tally", json_encode($teamPts));
// null team_points falls back to DEFAULT
$fb = 0; $fb += (int) (null ?? PointWindowService::DEFAULT_POINTS);
$fb === 1 ? ok("null team_points -> DEFAULT 1 fallback") : bad("fallback", "wrong");

echo "\n";
echo ($fails === 0) ? "ALL GREEN - $checks checks\n" : "$fails of $checks FAILED\n";
exit($fails === 0 ? 0 : 1);
