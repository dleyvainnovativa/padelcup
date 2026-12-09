<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A circuit: the umbrella that groups a series' seasons. Holds no points —
 * every season is a RankingSystem with its own ledger. Admin-managed.
 */
class Circuit extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'owner_label',
        'cover_image_path',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** Seasons, default-first then newest-first. */
    public function seasons(): HasMany
    {
        return $this->hasMany(RankingSystem::class)
            ->orderByDesc('is_default_season')
            ->orderByDesc('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The season the public page opens on: the flagged default, else the newest
     * active season, else the newest season. Uses the loaded relation if present.
     */
    public function defaultSeason(): ?RankingSystem
    {
        $seasons = $this->relationLoaded('seasons') ? $this->seasons : $this->seasons()->get();

        return $seasons->firstWhere('is_default_season', true)
            ?? $seasons->firstWhere('is_active', true)
            ?? $seasons->first();
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function coverImageUrl(): ?string
    {
        if (blank($this->cover_image_path)) return null;
        return Storage::disk(config('filesystems.default'))->url($this->cover_image_path);
    }
}
