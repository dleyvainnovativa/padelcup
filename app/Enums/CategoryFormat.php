<?php

namespace App\Enums;

enum CategoryFormat: string
{
    case RoundRobin = 'round_robin';
    case Elimination = 'elimination';
    case Hybrid = 'hybrid'; // groups -> knockout
    case TeamRoundRobin = 'team_round_robin'; // pairs grouped into teams (team events)

    public function label(): string
    {
        return match ($this) {
            self::RoundRobin => 'Round-robin',
            self::Elimination => 'Eliminación',
            self::Hybrid => 'Grupos → eliminación',
            self::TeamRoundRobin => 'Round-robin por equipos',
        };
    }

    public function hasGroups(): bool
    {
        return $this === self::RoundRobin || $this === self::Hybrid;
    }

    public function hasBracket(): bool
    {
        return $this === self::Elimination || $this === self::Hybrid;
    }

    /** Team round-robin uses its own draw (the planner), not groups/bracket. */
    public function isTeamRoundRobin(): bool
    {
        return $this === self::TeamRoundRobin;
    }
}
