<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Per-tournament impressions + clicks for an ad. Counters are incremented
 * atomically; a row is created on first touch.
 */
class AdStat extends Model
{
    protected $fillable = ['ad_id', 'tournament_id', 'impressions', 'clicks'];

    public function ad()
    {
        return $this->belongsTo(Ad::class);
    }

    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }

    /** Atomically bump a counter for (ad, tournament), creating the row if new. */
    public static function bump(int $adId, int $tournamentId, string $column, int $by = 1): void
    {
        $row = static::firstOrCreate(
            ['ad_id' => $adId, 'tournament_id' => $tournamentId],
            ['impressions' => 0, 'clicks' => 0],
        );
        $row->increment($column, $by);
    }
}
