<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A league round. Leaders submit availability + pairs while status is 'abierta';
 * the manager then closes it and (Phase 3) builds the calendar.
 */
class Jornada extends Model
{
    public const ABIERTA = 'abierta';
    public const CERRADA = 'cerrada';
    public const CALENDARIZADA = 'calendarizada';

    public const STATUSES = [self::ABIERTA, self::CERRADA, self::CALENDARIZADA];

    protected $fillable = [
        'league_id',
        'name',
        'starts_on',
        'ends_on',
        'submission_deadline',
        'status',
        'day_start',
        'day_end',
        'slot_minutes',
        'courts',
        'deadline_reminded_at',
    ];

    protected $casts = [
        'starts_on'           => 'date',
        'ends_on'             => 'date',
        'submission_deadline'  => 'datetime',
        'deadline_reminded_at' => 'datetime',
        'slot_minutes'         => 'integer',
        'courts'               => 'integer',
    ];

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(JornadaAvailability::class);
    }

    public function pairs(): HasMany
    {
        return $this->hasMany(LeaguePair::class);
    }

    public function fixtures(): HasMany
    {
        return $this->hasMany(TeamFixture::class)->orderBy('round')->orderBy('id');
    }

    public function matchups(): HasMany
    {
        return $this->hasMany(PairMatchup::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::ABIERTA;
    }

    public function statusLabel(): string
    {
        return [
            self::ABIERTA       => 'Abierta',
            self::CERRADA       => 'Cerrada',
            self::CALENDARIZADA => 'Calendarizada',
        ][$this->status] ?? $this->status;
    }

    /** Calendar days in the jornada window, inclusive, as 'Y-m-d'. */
    public function days(): array
    {
        if (! $this->starts_on || ! $this->ends_on) return [];
        $days = [];
        for ($d = $this->starts_on->copy(); $d->lte($this->ends_on); $d->addDay()) {
            $days[] = $d->toDateString();
        }
        return $days;
    }

    public function deadlinePassed(): bool
    {
        return $this->submission_deadline && Carbon::now()->gt($this->submission_deadline);
    }
}
