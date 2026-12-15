<?php

namespace App\Services\Stats;

use App\Enums\MatchState;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\Court;
use App\Models\GameMatch;
use App\Models\Pair;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\Venue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sponsor-facing statistics computed from tournament data (no Umami).
 * Give it a set of tournaments (a circuit's seasons, or one ranking's) and it
 * returns everything the PDF needs: headline tiles, participation, on-court
 * activity, a growth series, and the economic total.
 *
 * Identity for "unique people" is the normalized player name — the same key the
 * ranking leaderboard and the name-consolidation work use — so a person who
 * played in several tournaments counts once.
 */
class TournamentStatsService
{
    public function forTournaments(Collection $tournaments): array
    {
        $tournaments = $tournaments->unique('id')->values();
        $tids = $tournaments->pluck('id');

        if ($tids->isEmpty()) {
            return $this->empty();
        }

        // --- Structure --------------------------------------------------------
        $categories = Category::whereIn('tournament_id', $tids)->get(['id', 'tournament_id', 'format', 'play_format']);
        $cids = $categories->pluck('id');
        $catToT = $categories->pluck('tournament_id', 'id');       // category_id => tournament_id

        $pairs = Pair::whereIn('category_id', $cids)
            ->get(['id', 'category_id', 'is_singles', 'player1_id', 'player2_id']);

        // Player lookup (normalized name + whether reachable).
        $playerIds = $pairs->flatMap(fn (Pair $p) => array_filter([$p->player1_id, $p->player2_id]))->unique()->values();
        $players = Player::whereIn('id', $playerIds)->get(['id', 'normalized_name', 'email', 'phone'])->keyBy('id');

        // --- Participation -----------------------------------------------------
        $tournamentNorms = [];      // tournament_id => [norm => true]
        $globalNorms = [];          // norm => count of DISTINCT tournaments
        $entries = 0;               // player-slots (appearances)
        $reachable = [];            // norm => true if any matching player has email/phone

        foreach ($pairs as $pair) {
            $tid = $catToT[$pair->category_id] ?? null;
            if ($tid === null) continue;

            foreach (array_filter([$pair->player1_id, $pair->player2_id]) as $pid) {
                $player = $players[$pid] ?? null;
                if (! $player || blank($player->normalized_name)) continue;
                $norm = $player->normalized_name;
                $entries++;

                if (! isset($tournamentNorms[$tid][$norm])) {
                    $tournamentNorms[$tid][$norm] = true;
                    $globalNorms[$norm] = ($globalNorms[$norm] ?? 0) + 1;  // +1 distinct tournament
                }
                if (filled($player->email) || filled($player->phone)) {
                    $reachable[$norm] = true;
                }
            }
        }

        $uniquePeople = count($globalNorms);
        $repeatPeople = collect($globalNorms)->filter(fn ($n) => $n > 1)->count();
        $pairsCount = $pairs->count();
        $singles = $pairs->where('is_singles', true)->count();
        $doubles = $pairsCount - $singles;

        // --- On-court activity -------------------------------------------------
        $matches = GameMatch::whereIn('category_id', $cids)
            ->get(['category_id', 'court_id', 'starts_at', 'started_at', 'ended_at', 'duration_minutes', 'state', 'winner_pair_id']);

        $played = $matches->filter(fn ($m) => $m->winner_pair_id !== null || $m->state === MatchState::Confirmed);

        $totalMinutes = $played->sum(function ($m) {
            if ($m->duration_minutes) return (int) $m->duration_minutes;
            if ($m->started_at && $m->ended_at) return max(0, (int) round($m->started_at->diffInMinutes($m->ended_at, false)));
            return 0;
        });
        $courtsUsed = $matches->pluck('court_id')->filter()->unique()->count();
        $avgMatch = $played->count() ? (int) round($totalMinutes / max(1, $played->count())) : 0;

        // Busiest day (by matches with a date we can read).
        $byDay = $matches->groupBy(function ($m) {
            $d = $m->started_at ?? $m->starts_at;
            return $d ? $d->toDateString() : null;
        })->forget(null)->map->count()->sortDesc();
        $busiestDay = $byDay->keys()->first();
        $busiestDayCount = $byDay->first() ?? 0;

        // --- Venues / courts / days -------------------------------------------
        $venues = Venue::whereIn('tournament_id', $tids)->get(['id']);
        $courts = Court::whereIn('venue_id', $venues->pluck('id'))->count();

        $totalDays = 0;
        foreach ($tournaments as $t) {
            $totalDays += $this->tournamentDays($t);
        }

        $starts = $tournaments->pluck('starts_on')->filter();
        $ends = $tournaments->pluck('ends_on')->filter();
        $dateFrom = $starts->min();
        $dateTo = $ends->max() ?: $starts->max();

        // --- Growth + new/returning (chronological) ---------------------------
        $ordered = $tournaments->sortBy(fn ($t) => $t->starts_on?->timestamp ?? PHP_INT_MAX)->values();
        $seen = [];
        $growth = [];
        foreach ($ordered as $t) {
            $norms = array_keys($tournamentNorms[$t->id] ?? []);
            $new = 0;
            foreach ($norms as $n) {
                if (! isset($seen[$n])) { $new++; $seen[$n] = true; }
            }
            $growth[] = [
                'label'     => $t->starts_on ? $t->starts_on->format('M Y') : $t->name,
                'name'      => $t->name,
                'people'    => count($norms),
                'new'       => $new,
                'returning' => count($norms) - $new,
            ];
        }

        // --- Economic ----------------------------------------------------------
        $paidQuery = Payment::where('status', PaymentStatus::Paid)
            ->whereHas('registration', fn ($q) => $q->whereHas('category', fn ($q2) => $q2->whereIn('tournament_id', $tids)));
        $revenueCentavos = (int) (clone $paidQuery)->sum('amount_centavos');
        $paidCount = (clone $paidQuery)->count();

        // --- Formats -----------------------------------------------------------
        $formats = $categories->pluck('format')->filter()->map(fn ($f) => $f instanceof \BackedEnum ? $f->value : (string) $f)->unique()->values()->all();

        return [
            'tournaments_count' => $tournaments->count(),
            'categories_count'  => $categories->count(),
            'unique_people'     => $uniquePeople,
            'repeat_people'     => $repeatPeople,
            'repeat_pct'        => $uniquePeople ? round($repeatPeople / $uniquePeople * 100) : 0,
            'entries'           => $entries,
            'pairs'             => $pairsCount,
            'singles'           => $singles,
            'doubles'           => $doubles,
            'reachable'         => count($reachable),
            'reachable_pct'     => $uniquePeople ? round(count($reachable) / $uniquePeople * 100) : 0,
            'matches_played'    => $played->count(),
            'matches_total'     => $matches->count(),
            'play_hours'        => (int) round($totalMinutes / 60),
            'avg_match_minutes' => $avgMatch,
            'courts_used'       => $courtsUsed,
            'courts_total'      => $courts,
            'venues'            => $venues->count(),
            'days'              => $totalDays,
            'date_from'         => $dateFrom,
            'date_to'           => $dateTo,
            'busiest_day'       => $busiestDay,
            'busiest_day_count' => $busiestDayCount,
            'formats'           => $formats,
            'growth'            => $growth,
            'revenue_centavos'  => $revenueCentavos,
            'paid_count'        => $paidCount,
        ];
    }

    private function tournamentDays(Tournament $t): int
    {
        if ($t->starts_on && $t->ends_on) {
            return (int) $t->starts_on->diffInDays($t->ends_on) + 1;
        }
        return $t->starts_on ? 1 : 0;
    }

    private function empty(): array
    {
        return array_merge(array_fill_keys([
            'tournaments_count', 'categories_count', 'unique_people', 'repeat_people', 'repeat_pct',
            'entries', 'pairs', 'singles', 'doubles', 'reachable', 'reachable_pct',
            'matches_played', 'matches_total', 'play_hours', 'avg_match_minutes',
            'courts_used', 'courts_total', 'venues', 'days', 'busiest_day_count',
            'revenue_centavos', 'paid_count',
        ], 0), [
            'date_from' => null, 'date_to' => null, 'busiest_day' => null,
            'formats' => [], 'growth' => [],
        ]);
    }
}
