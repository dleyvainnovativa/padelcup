<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A league team: a region's squad, run by a leader who enters a scoped portal
 * through a magic link (leader_token). Roster reuses Player.
 */
class Team extends Model
{
    protected $fillable = [
        'league_id',
        'name',
        'region',
        'cover_image_path',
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

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'team_players')->withTimestamps();
    }

    public function managedBy(?User $user): bool
    {
        return $this->league && $this->league->managedBy($user);
    }

    public static function newToken(): string
    {
        return Str::random(48);
    }

    /** Absolute magic-link URL for the leader (null until the subdomain is live). */
    public function leaderUrl(): ?string
    {
        if (blank($this->leader_token) || ! \Route::has('league.leader.enter')) {
            return null;
        }
        return route('league.leader.enter', $this->leader_token);
    }

    public function coverImageUrl(): ?string
    {
        if (blank($this->cover_image_path)) return null;
        return Storage::disk(config('filesystems.default'))->url($this->cover_image_path);
    }
}
