<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PairMatchup extends Model
{
    protected $fillable = [
        'team_fixture_id', 'jornada_id', 'category_label',
        'home_pair_id', 'away_pair_id',
        'scheduled_day', 'start_time', 'court',
        'home_sets', 'away_sets', 'home_games', 'away_games', 'reported_at',
    ];

    protected $casts = [
        'scheduled_day' => 'date',
        'reported_at'   => 'datetime',
    ];

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(TeamFixture::class, 'team_fixture_id');
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(Jornada::class);
    }

    public function homePair(): BelongsTo
    {
        return $this->belongsTo(LeaguePair::class, 'home_pair_id');
    }

    public function awayPair(): BelongsTo
    {
        return $this->belongsTo(LeaguePair::class, 'away_pair_id');
    }

    public function isScheduled(): bool
    {
        return $this->scheduled_day !== null && $this->start_time !== null;
    }

    /** Normalized names of all players across both pairs (for availability checks). */
    public function playerNorms(): array
    {
        $norms = [];
        foreach ([$this->homePair, $this->awayPair] as $pair) {
            if (! $pair) continue;
            foreach ([$pair->player1, $pair->player2] as $pl) {
                if ($pl && $pl->normalized_name) $norms[] = $pl->normalized_name;
            }
        }
        return array_values(array_unique($norms));
    }

    public function startLabel(): ?string
    {
        return $this->start_time ? substr((string) $this->start_time, 0, 5) : null;
    }

    public function hasResult(): bool
    {
        return $this->reported_at !== null && $this->home_sets !== null && $this->away_sets !== null;
    }

    /** 'home' | 'away' | 'draw' | null — winner by sets, then games. */
    public function winnerSide(): ?string
    {
        if (! $this->hasResult()) return null;
        if ($this->home_sets > $this->away_sets) return 'home';
        if ($this->away_sets > $this->home_sets) return 'away';
        // Equal sets → fall back to games; equal games → draw (rare in padel).
        $hg = (int) $this->home_games; $ag = (int) $this->away_games;
        if ($hg > $ag) return 'home';
        if ($ag > $hg) return 'away';
        return 'draw';
    }

    public function scoreLabel(): ?string
    {
        if (! $this->hasResult()) return null;
        $s = "{$this->home_sets}–{$this->away_sets}";
        if ($this->home_games !== null && $this->away_games !== null) {
            $s .= " ({$this->home_games}–{$this->away_games})";
        }
        return $s;
    }
}
