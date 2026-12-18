<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A time window that sets how many points a match is worth when it is scheduled
 * within it (team events). E.g. Friday 08:00–12:00 → 1 pt, Friday 12:00–23:00 → 2.
 */
class TournamentPointWindow extends Model
{
    protected $fillable = [
        'tournament_id',
        'weekday',
        'starts_at',
        'ends_at',
        'points',
    ];

    protected $casts = [
        'weekday' => 'integer',
        'points'  => 'integer',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    /** 0=Sun … 6=Sat → Spanish label. */
    public static function weekdayLabel(int $w): string
    {
        return ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'][$w] ?? (string) $w;
    }
}
