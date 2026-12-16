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
    ];

    protected $casts = [
        'scheduled_day' => 'date',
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
}
