<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A team league, owned by a manager. Phase 0 is the foundation only; teams,
 * jornadas, fixtures and standings are added in later phases.
 */
class League extends Model
{
    protected $fillable = [
        'manager_id',
        'name',
        'slug',
        'region',
        'description',
        'cover_image_path',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class)->orderBy('name');
    }

    public function jornadas(): HasMany
    {
        return $this->hasMany(Jornada::class)->orderByDesc('starts_on');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** Can $user manage this league? Owner or admin. */
    public function managedBy(?User $user): bool
    {
        return $user && ($user->isAdmin() || $this->manager_id === $user->id);
    }

    public function coverImageUrl(): ?string
    {
        if (blank($this->cover_image_path)) return null;
        return Storage::disk(config('filesystems.default'))->url($this->cover_image_path);
    }
}
