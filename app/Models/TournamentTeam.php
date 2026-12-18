<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A team in a team-event tournament: a squad run by a leader who enters a
 * scoped portal through a magic link (leader_token, Phase 3). Pairs are assigned
 * to the team per category by the leader. Mirrors the league Team pattern but is
 * tournament-scoped.
 */
class TournamentTeam extends Model
{
    protected $fillable = [
        'tournament_id',
        'name',
        'region',
        'leader_name',
        'leader_email',
        'leader_phone',
        'leader_token',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $hidden = ['leader_token'];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    /** Pairs assigned to this team (across categories). */
    public function pairs(): HasMany
    {
        return $this->hasMany(Pair::class, 'tournament_team_id');
    }

    /** Per-category roster entries (who the team can field in each category). */
    public function rosterEntries(): HasMany
    {
        return $this->hasMany(TeamRosterEntry::class, 'tournament_team_id');
    }

    public function managedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        return $user->isAdmin() || ($this->tournament && $this->tournament->manager_id === $user->id);
    }

    public static function newToken(): string
    {
        return Str::random(48);
    }

    /** Absolute magic-link URL for the leader (null until the Phase 3 route exists). */
    public function leaderUrl(): ?string
    {
        if (blank($this->leader_token) || ! \Route::has('tournament.team.enter')) {
            return null;
        }
        return route('tournament.team.enter', $this->leader_token);
    }
}
