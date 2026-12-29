<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A player's availability for one day of a team-event tournament, set by the
 * team leader. Mirrors the league's JornadaAvailability shape: a full-day
 * "unavailable" flag, or an optional [earliest, latest] time window. Consumed by
 * the availability-aware auto-scheduler (Phase 5).
 */
class TournamentPlayerAvailability extends Model
{
    protected $table = 'tournament_player_availability';

    protected $fillable = [
        'tournament_id',
        'tournament_team_id',
        'player_id',
        'day',
        'unavailable',
        'earliest_time',
        'latest_time',
    ];

    protected $casts = [
        'day' => 'date',
        'unavailable' => 'boolean',
    ];

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class, 'tournament_team_id');
    }
}
