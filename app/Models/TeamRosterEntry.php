<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One player's membership on a team's roster for a specific category (team
 * events). Populated by the special import; the leader sets per-player tier
 * eligibility and availability from these. Fixtures are generated from the
 * roster (no hand-built pairs).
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

    /**
     * The point tiers this player is eligible to play in the category. NO rows
     * means eligible for every tier (the safe default) — use eligibleTierIds()
     * to resolve that, rather than reading this relation directly.
     */
    public function pointTiers(): BelongsToMany
    {
        return $this->belongsToMany(
            CategoryPointTier::class,
            'team_player_point_tiers',
            'tournament_team_player_id',
            'category_point_tier_id',
        );
    }

    /**
     * Resolved eligible tier ids: the explicit pivot set when present, otherwise
     * ALL of the category's tiers (a rostered player always plays). Pass the
     * category's tier ids to avoid a query when you already have them.
     *
     * @param  int[]|null  $allCategoryTierIds
     * @return int[]
     */
    public function eligibleTierIds(?array $allCategoryTierIds = null): array
    {
        $explicit = $this->relationLoaded('pointTiers')
            ? $this->pointTiers->pluck('id')->all()
            : $this->pointTiers()->pluck('category_point_tiers.id')->all();

        if (count($explicit) > 0) {
            return array_map('intval', $explicit);
        }

        $all = $allCategoryTierIds
            ?? \App\Models\CategoryPointTier::where('category_id', $this->category_id)->pluck('id')->all();

        return array_map('intval', $all);
    }
}
