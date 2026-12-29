<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tier of a category's team-player points schedule: a point value and how
 * many matches each eligible player plays at that value. The schedule defines
 * both the QUANTITY of matches per player (M = Σ matches_per_player over the
 * tiers a player is eligible for) and each match's nominal point VALUE.
 */
class CategoryPointTier extends Model
{
    protected $fillable = [
        'category_id',
        'points',
        'matches_per_player',
        'label',
        'sort_order',
    ];

    protected $casts = [
        'points' => 'integer',
        'matches_per_player' => 'integer',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
