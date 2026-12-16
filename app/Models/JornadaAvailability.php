<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-jornada player availability. Mirrors PlayerAvailability so the scheduler
 * consumes the same shape in Phase 3.
 */
class JornadaAvailability extends Model
{
    protected $fillable = [
        'jornada_id',
        'normalized_name',
        'day',
        'unavailable',
        'earliest_time',
        'latest_time',
    ];

    protected $casts = [
        'day'         => 'date',
        'unavailable' => 'boolean',
    ];

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(Jornada::class);
    }

    /**
     * [ normalized_name => [ 'Y-m-d' => ['from'=>'HH:MM'|null, 'until'=>'HH:MM'|null, 'off'=>bool] ] ]
     * Same shape as PlayerAvailability::windowsFor() — ready for the scheduler.
     */
    public static function windowsFor(Jornada $jornada): array
    {
        $map = [];
        foreach (static::where('jornada_id', $jornada->id)->get() as $row) {
            $day = $row->day->toDateString();
            if ($row->unavailable) {
                $map[$row->normalized_name][$day] = ['from' => null, 'until' => null, 'off' => true];
                continue;
            }
            $map[$row->normalized_name][$day] = [
                'from'  => $row->earliest_time ? substr((string) $row->earliest_time, 0, 5) : null,
                'until' => $row->latest_time ? substr((string) $row->latest_time, 0, 5) : null,
                'off'   => false,
            ];
        }
        return $map;
    }
}
