<?php

namespace App\Services\League;

use App\Models\Jornada;
use App\Models\JornadaAvailability;
use App\Models\PairMatchup;
use Illuminate\Support\Facades\DB;

/**
 * Greedy league calendar: assigns each pair matchup a day + time slot + court
 * within the jornada window, honouring player availability (reusing the Phase 2
 * availability map) and never double-booking a player in the same slot.
 *
 * This is a purpose-built league slotter — NOT the tournament SchedulingService.
 * League matchups aren't tournament matches (no groups/brackets/named courts), so
 * forcing them through that engine would be fragile. It reuses the availability
 * DATA/shape (JornadaAvailability::windowsFor), which is the real win.
 */
class LeagueScheduler
{
    public function schedule(Jornada $jornada): array
    {
        $matchups = PairMatchup::where('jornada_id', $jornada->id)
            ->with(['homePair.player1:id,normalized_name', 'homePair.player2:id,normalized_name',
                    'awayPair.player1:id,normalized_name', 'awayPair.player2:id,normalized_name',
                    'fixture:id,round'])
            ->get();

        $windows = JornadaAvailability::windowsFor($jornada);
        $days = $jornada->days();

        $dayStart = $this->min($jornada->day_start, '09:00');
        $dayEnd   = $this->min($jornada->day_end, '21:00');
        $slot     = max(15, (int) ($jornada->slot_minutes ?: 90));
        $courts   = max(1, (int) ($jornada->courts ?: 2));

        // Discrete slot start minutes for a day.
        $slotStarts = [];
        for ($t = $dayStart; $t + $slot <= $dayEnd; $t += $slot) {
            $slotStarts[] = $t;
        }

        $busy = [];       // [norm][day][start] = true
        $courtLoad = [];  // [day][start] = count

        $scheduled = 0;
        $unscheduled = [];

        // Order: fixtures with tighter availability first is ideal, but keep it
        // deterministic and simple — by round then id.
        $ordered = $matchups->sortBy(fn ($m) => [$m->fixture?->round ?? 0, $m->id])->values();

        return DB::transaction(function () use ($ordered, $days, $slotStarts, $slot, $courts, $windows, &$busy, &$courtLoad, &$scheduled, &$unscheduled) {
            // Reset previous scheduling (idempotent re-runs).
            foreach ($ordered as $m) {
                $m->update(['scheduled_day' => null, 'start_time' => null, 'court' => null]);
            }

            foreach ($ordered as $m) {
                $norms = $m->playerNorms();
                $placed = false;

                foreach ($days as $day) {
                    if (! $this->allAvailableOnDay($norms, $day, $windows)) continue;

                    foreach ($slotStarts as $start) {
                        // Court capacity.
                        if (($courtLoad[$day][$start] ?? 0) >= $courts) continue;
                        // Slot must fit every player's window that day.
                        if (! $this->slotFits($norms, $day, $start, $slot, $windows)) continue;
                        // No player already booked this slot.
                        $clash = false;
                        foreach ($norms as $nn) {
                            if (! empty($busy[$nn][$day][$start])) { $clash = true; break; }
                        }
                        if ($clash) continue;

                        // Place it.
                        $court = ($courtLoad[$day][$start] ?? 0) + 1;
                        $m->update([
                            'scheduled_day' => $day,
                            'start_time'    => $this->fmt($start),
                            'court'         => $court,
                        ]);
                        $courtLoad[$day][$start] = $court;
                        foreach ($norms as $nn) $busy[$nn][$day][$start] = true;
                        $scheduled++;
                        $placed = true;
                        break 2;
                    }
                }

                if (! $placed) {
                    $label = ($m->homePair?->name() ?? 'P1') . ' vs ' . ($m->awayPair?->name() ?? 'P2');
                    $unscheduled[] = $label . ($m->category_label ? " ({$m->category_label})" : '');
                }
            }

            return ['scheduled' => $scheduled, 'unscheduled' => $unscheduled, 'total' => $ordered->count()];
        });
    }

    private function allAvailableOnDay(array $norms, string $day, array $windows): bool
    {
        foreach ($norms as $nn) {
            $w = $windows[$nn][$day] ?? null;
            if ($w && ! empty($w['off'])) return false;   // explicitly off
        }
        return true;
    }

    private function slotFits(array $norms, string $day, int $start, int $slot, array $windows): bool
    {
        $end = $start + $slot;
        foreach ($norms as $nn) {
            $w = $windows[$nn][$day] ?? null;
            if (! $w) continue; // no entry → unrestricted within day window
            $from = $w['from'] ? $this->min($w['from'], null) : null;
            $until = $w['until'] ? $this->min($w['until'], null) : null;
            if ($from !== null && $start < $from) return false;
            if ($until !== null && $end > $until) return false;
        }
        return true;
    }

    /** 'HH:MM' → minutes; null default returns the parsed value only. */
    private function min(?string $hhmm, ?string $default): int
    {
        $v = $hhmm ?: $default;
        if (! $v) return 0;
        [$h, $m] = array_pad(explode(':', substr($v, 0, 5)), 2, '0');
        return ((int) $h) * 60 + (int) $m;
    }

    private function fmt(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
