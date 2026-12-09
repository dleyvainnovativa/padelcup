<?php

namespace App\Models;

use App\Enums\RankingAchievement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named ranking with its own points schedule. Owned by an association (AVP,
 * regional league) or Voleo itself. Feeds off many tournaments (pivot) and
 * accumulates points into the ranking_points ledger.
 */
class RankingSystem extends Model
{
    protected $fillable = [
        'name',
        'owner_label',
        'cover_image_path',
        'scope',
        'admin_managed',
        'stacking',
        'points',
        'is_active',
        'created_by',
        // Circuit/season fields (a season of a circuit; null circuit = standalone).
        'circuit_id',
        'season_label',
        'is_default_season',
        // Per-season public info sections.
        'rules',
        'partners',
        'calendar',
    ];

    protected $casts = [
        'points'            => 'array',   // { achievement_key => points }
        'is_active'         => 'boolean',
        'admin_managed'     => 'boolean',
        'is_default_season' => 'boolean',
        'rules'             => 'array',   // [ { title, body } ]
        'partners'          => 'array',   // [ { name, url, tier, logo_path } ]
        'calendar'          => 'array',   // [ { name, date, venue, status, url } ]
    ];

    /** Public info helpers — always return a clean list. */
    public function rulesList(): array    { return array_values($this->rules ?? []); }
    public function partnersList(): array { return array_values($this->partners ?? []); }
    public function calendarList(): array { return array_values($this->calendar ?? []); }

    public function hasPublicInfo(): bool
    {
        return $this->rulesList() || $this->partnersList() || $this->calendarList();
    }

    /** Public URL for a partner logo path (null-safe). */
    public function logoUrl(?string $path): ?string
    {
        if (blank($path)) return null;
        return \Illuminate\Support\Facades\Storage::disk(config('filesystems.default'))->url($path);
    }

    /** The circuit this system is a season of (null = standalone ranking). */
    public function circuit(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Circuit::class);
    }

    /**
     * An admin-managed ("global"/association) ranking: fed by tournaments from
     * ANY manager, editable only by admins, invisible to managers, and
     * aggregated owner-agnostically (same name merges across managers).
     */
    public function isAdminManaged(): bool
    {
        return (bool) $this->admin_managed;
    }

    /** Tournaments that feed this ranking. Pivot carries finalized_at. */
    public function tournaments(): BelongsToMany
    {
        return $this->belongsToMany(Tournament::class, 'ranking_system_tournament')
            ->withPivot('finalized_at', 'points_override', 'excluded_category_ids')
            ->withTimestamps();
    }

    /** Every ledger row for this system. */
    public function points(): HasMany
    {
        return $this->hasMany(RankingPoint::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // --- Points schedule helpers ------------------------------------------

    /** Points for one achievement (0 if unset). */
    public function pointsFor(RankingAchievement|string $achievement): int
    {
        $key = $achievement instanceof RankingAchievement ? $achievement->value : $achievement;
        return (int) (($this->points ?? [])[$key] ?? 0);
    }

    public function isCumulative(): bool
    {
        return ($this->stacking ?? 'cumulative') === 'cumulative';
    }

    /**
     * Return the full schedule as [RankingAchievement => points], filling any
     * missing achievement with 0. Used by the points editor so the form always
     * shows every achievement even if the stored JSON is partial.
     */
    public function schedule(): array
    {
        $out = [];
        foreach (RankingAchievement::cases() as $a) {
            $out[$a->value] = $this->pointsFor($a);
        }
        return $out;
    }

    /** Convenience: seed a new system with the default Voleo schedule. */
    public static function defaultPoints(): array
    {
        return RankingAchievement::defaultSchedule();
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
    public function coverImageUrl(): ?string
    {
        if (blank($this->cover_image_path)) return null;
        return \Illuminate\Support\Facades\Storage::disk(config('filesystems.default'))
            ->url($this->cover_image_path);
    }
}
