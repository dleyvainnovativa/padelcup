<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pair built by a team leader for one jornada, with a free-text category label.
 */
class LeaguePair extends Model
{
    protected $fillable = [
        'jornada_id',
        'team_id',
        'player1_id',
        'player2_id',
        'category_label',
    ];

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(Jornada::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function player1(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player1_id');
    }

    public function player2(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player2_id');
    }

    public function name(): string
    {
        $a = $this->player1?->name ?? '—';
        $b = $this->player2?->name;
        return $b ? "{$a} / {$b}" : $a;
    }

    /** Player ids in this pair (for roster/uniqueness checks). */
    public function playerIds(): array
    {
        return array_values(array_filter([$this->player1_id, $this->player2_id]));
    }
}
