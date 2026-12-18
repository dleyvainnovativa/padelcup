<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One player's membership on a team's roster for a specific category (team
 * events). Populated by the special import; the leader builds pairs from these.
 */
class TeamRosterEntry extends Model
{
    protected $table = 'tournament_team_players';

    protected $fillable = [
        'tournament_team_id',
        'category_id',
        'player_id',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class, 'tournament_team_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }
}
