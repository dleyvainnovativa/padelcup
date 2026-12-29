<?php

namespace App\Models;

use App\Enums\CategoryFormat;
use App\Enums\RegistrationStatus;
use App\Enums\CategoryPlayFormat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'tournament_id',
        'name',
        'public_hidden',
        'slug',
        'format',
        'play_format',
        'group_format',
        'mexicano_pairing',
        'preferred_group_size',
        'advance_per_group',
        'extra_qualifiers',
        'bracket_seeding',
        'bracket_separation',
        'min_pairs',
        'max_pairs',
        'trr_pairs_per_team',
        'trr_matches_per_pair',
        'trr_players_per_team',
        'price_centavos',
        'registration_opens_at',
        'registration_closes_at',
        'tint',
        'has_third_place',
        'whatsapp_group_url',
        'category_key',
        'winners_per_group',
    ];

    protected static function booted(): void
    {
        static::creating(function (Category $c) {
            if (blank($c->slug)) {
                $c->slug = static::uniqueSlug($c->name, $c->tournament_id);
            }
        });

        // NEW — normalized cross-tournament key, always derived from the name.
        // saving() fires on both insert and update, so renames stay in sync.
        static::saving(function (Category $c) {
            $c->category_key = static::normalizeKey($c->name);
        });
    }

    /** Slug unique within a tournament. */
    public static function uniqueSlug(string $name, ?int $tournamentId): string
    {
        $base = \Illuminate\Support\Str::slug($name) ?: 'categoria';
        $slug = $base;
        $i = 1;
        while (static::withTrashed()->where('tournament_id', $tournamentId)->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    protected function casts(): array
    {
        return [
            'format' => CategoryFormat::class,
            'play_format' => CategoryPlayFormat::class,
            'group_format' => \App\Enums\GroupFormat::class,
            'bracket_seeding' => \App\Enums\BracketSeeding::class,
            'mexicano_pairing' => \App\Enums\MexicanoPairing::class,
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'has_third_place' => 'boolean',
            'public_hidden' => 'boolean',
            'winners_per_group' => 'array',
            'bracket_separation' => 'array',
        ];
    }

    /**
     * Categories visible to the public (calendar, pantalla, public category
     * list). The admin dashboard never uses this scope — it always shows all.
     */
    public function scopePublicVisible($query)
    {
        return $query->where('public_hidden', false);
    }

    // --- Relationships -------------------------------------------------

    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    public function pairs()
    {
        return $this->hasMany(Pair::class);
    }

    /** The team-player points schedule (tiers), ordered for display. */
    public function pointTiers()
    {
        return $this->hasMany(\App\Models\CategoryPointTier::class)
            ->orderBy('sort_order')
            ->orderBy('points');
    }

    public function groups()
    {
        return $this->hasMany(Group::class)->orderBy('position');
    }

    public function matches()
    {
        return $this->hasMany(GameMatch::class);
    }

    /** Confirmed pairs eligible for the draw (in the pool). */
    public function poolPairs()
    {
        return $this->pairs()->whereHas('registration', function ($q) {
            $q->where('status', RegistrationStatus::Confirmed->value);
        });
    }

    public function registrations()
    {
        return $this->hasMany(Registration::class);
    }

    public function confirmedRegistrations()
    {
        return $this->registrations()->where('status', RegistrationStatus::Confirmed->value);
    }

    // --- Capacity ------------------------------------------------------

    /** Count of pairs occupying a slot (confirmed + holding). */
    public function occupiedSlots(): int
    {
        return $this->registrations()
            ->whereIn('status', [
                RegistrationStatus::Confirmed->value,
                RegistrationStatus::PendingPayment->value,
            ])
            ->count();
    }

    public function isFull(): bool
    {
        return $this->max_pairs !== null && $this->occupiedSlots() >= $this->max_pairs;
    }

    public function belowMinimum(): bool
    {
        return $this->occupiedSlots() < $this->min_pairs;
    }

    // --- Money ---------------------------------------------------------

    public function priceFormatted(): string
    {
        return '$' . number_format($this->price_centavos / 100, 2) . ' MXN';
    }

    public function tintClass(): string
    {
        return 'cat-tint-' . (($this->tint - 1) % 6 + 1);
    }

    /**
     * Total pairs advancing to the bracket in a hybrid category:
     * (winners per group × number of groups) + extra qualifiers.
     * groupCount is passed in since groups are generated in Phase 5.
     */
    public function qualifiersTotal(int $groupCount): int
    {
        return $this->autoQualifiersTotal($groupCount) + (int) $this->extra_qualifiers;
    }

    /**
     * Auto (non-extra) qualifiers across the first $groupCount groups, honouring
     * per-group overrides (winners_per_group). Equals advance_per_group ×
     * groupCount when there are no overrides.
     */
    public function autoQualifiersTotal(int $groupCount): int
    {
        $total = 0;
        for ($i = 0; $i < $groupCount; $i++) {
            $total += $this->winnersForGroupPosition($i);
        }
        return $total;
    }
    public static function normalizeKey(?string $name): string
    {
        $name = \Illuminate\Support\Str::lower(trim((string) $name));
        $name = \Illuminate\Support\Str::ascii($name);   // strip accents
        return preg_replace('/\s+/', ' ', $name);
    }
    /** True when this category's bracket is seeded from the overall table. */
    public function usesOverallSeeding(): bool
    {
        return $this->bracket_seeding === \App\Enums\BracketSeeding::Overall;
    }

    public function isSingles(): bool
    {
        return $this->play_format === \App\Enums\CategoryPlayFormat::Singles;
    }

    /** True when this category uses the team round-robin format. */
    public function isTeamRoundRobin(): bool
    {
        return $this->format === CategoryFormat::TeamRoundRobin;
    }

    /**
     * Tiers shaped for TeamPlayerPlanner: [['points'=>int,'count'=>int], ...].
     * Reads the loaded pointTiers relation.
     */
    public function trrTierSpec(): array
    {
        return $this->pointTiers
            ->map(fn($t) => ['points' => (int) $t->points, 'count' => (int) $t->matches_per_player])
            ->values()
            ->all();
    }

    public function winnersForGroupPosition(int $position): int
    {
        $map = $this->winners_per_group ?? [];
        // JSON keys come back as strings.
        $override = $map[(string) $position] ?? ($map[$position] ?? null);
        $n = is_numeric($override) ? (int) $override : (int) $this->advance_per_group;
        return max(1, $n);
    }

    /** True if any per-group override differs from the global count. */
    public function hasPerGroupWinners(): bool
    {
        foreach (($this->winners_per_group ?? []) as $n) {
            if ((int) $n !== (int) $this->advance_per_group) return true;
        }
        return false;
    }
}
