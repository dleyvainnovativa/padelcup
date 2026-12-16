<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamFixture extends Model
{
    protected $fillable = ['jornada_id', 'home_team_id', 'away_team_id', 'round'];

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(Jornada::class);
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function matchups(): HasMany
    {
        return $this->hasMany(PairMatchup::class);
    }

    public function label(): string
    {
        return ($this->homeTeam?->name ?? '—') . ' vs ' . ($this->awayTeam?->name ?? '—');
    }
}
