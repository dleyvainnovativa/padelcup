<?php

namespace App\Services\TeamRoundRobin;

use App\Models\GameMatch;
use App\Models\Tournament;
use Carbon\Carbon;

/**
 * Resolves how many points a team-RR match is worth and freezes that value onto
 * the match when its result is confirmed (read by TeamLeaderboardService).
 *
 * Two sources, chosen per tournament:
 *   - DEFAULT: the match's point TIER nominal value (category_point_tiers.points)
 *     — the schedule defines both quantity and value.
 *   - OPTIONAL (tournament.team_points_from_windows = true): the value is
 *     resolved from the time WINDOW the match is scheduled in (weekday + range →
 *     points), defaulting to 1 when nothing matches. The tier still fixes how
 *     many matches each player plays; only the value floats with the clock.
 */
class PointWindowService
{
    public const DEFAULT_POINTS = 1;
    private const TZ = 'America/Mexico_City';

    /** Per-request cache of normalized windows, keyed by tournament id. */
    private static array $cache = [];

    /** Points for a match scheduled at $startsAt (window mode; default otherwise). */
    public function pointsFor(Tournament $tournament, ?Carbon $startsAt): int
    {
        if (! $startsAt) {
            return self::DEFAULT_POINTS;
        }

        $local = $startsAt->copy()->timezone(self::TZ);
        $weekday = (int) $local->dayOfWeek;       // 0=Sun … 6=Sat
        $hms = $local->format('H:i:s');

        return self::resolvePoints($this->windowsFor($tournament), $weekday, $hms);
    }

    /** Normalized windows for a tournament, cached for the request. */
    private function windowsFor(Tournament $tournament): array
    {
        if (! isset(self::$cache[$tournament->id])) {
            $windows = $tournament->relationLoaded('pointWindows')
                ? $tournament->pointWindows
                : $tournament->pointWindows()->get();

            self::$cache[$tournament->id] = $windows->map(fn ($w) => [
                'weekday' => (int) $w->weekday,
                'starts_at' => $this->timeStr($w->starts_at),
                'ends_at' => $this->timeStr($w->ends_at),
                'points' => (int) $w->points,
            ])->all();
        }

        return self::$cache[$tournament->id];
    }

    /**
     * Pure resolver (no DB): first window whose weekday matches and whose
     * [start, end) contains $hms wins; otherwise the default. Unit-tested.
     *
     * @param array<int, array{weekday:int,starts_at:string,ends_at:string,points:int}> $windows
     */
    public static function resolvePoints(array $windows, int $weekday, string $hms): int
    {
        foreach ($windows as $w) {
            if ((int) $w['weekday'] !== $weekday) {
                continue;
            }
            if ($hms >= $w['starts_at'] && $hms < $w['ends_at']) {
                return (int) $w['points'];
            }
        }
        return self::DEFAULT_POINTS;
    }

    /** Pure half-open interval overlap test. Unit-tested. */
    public static function intervalsOverlap(string $s1, string $e1, string $s2, string $e2): bool
    {
        return $s1 < $e2 && $s2 < $e1;
    }

    /**
     * Freeze the point value on a team-RR match (call at confirmation). The
     * value is the match's tier nominal by default, or the time-window value
     * when the tournament opts into window-based points. No-op for other formats.
     */
    public function freezeForMatch(GameMatch $match): void
    {
        if (! $match->category || ! $match->category->isTeamRoundRobin()) {
            return;
        }

        $tournament = $match->category->tournament;

        if ($tournament && $tournament->team_points_from_windows) {
            $points = $this->pointsFor($tournament, $match->starts_at);
        } else {
            // Default: the tier's nominal value (schedule = quantity + value).
            $points = $match->pointTier?->points ?? self::DEFAULT_POINTS;
        }

        $match->forceFill(['team_points' => (int) $points])->saveQuietly();
    }

    /**
     * Would a window (weekday,start,end) overlap any existing one for the
     * tournament? $ignoreId skips a row (for edits). Half-open intervals.
     */
    public function overlaps(Tournament $tournament, int $weekday, string $start, string $end, ?int $ignoreId = null): bool
    {
        $start = $this->timeStr($start);
        $end = $this->timeStr($end);

        return $tournament->pointWindows()
            ->where('weekday', $weekday)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get()
            ->contains(fn ($w) => self::intervalsOverlap($start, $end, $this->timeStr($w->starts_at), $this->timeStr($w->ends_at)));
    }

    private function timeStr($t): string
    {
        $s = (string) $t;
        return strlen($s) === 5 ? $s . ':00' : $s;
    }
}
