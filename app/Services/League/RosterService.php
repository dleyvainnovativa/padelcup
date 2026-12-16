<?php

namespace App\Services\League;

use App\Models\Player;
use App\Models\Team;

/**
 * Shared roster logic for both the manager dashboard and the leader portal.
 * Reuses Player with the app's normalized-name dedupe so a player already in the
 * system (from tournaments or another team) is matched, not duplicated.
 */
class RosterService
{
    /**
     * Add a player to a team's roster. Matches an existing player by normalized
     * name; creates one only if none exists. Idempotent on the roster link.
     */
    public function addPlayer(Team $team, array $data): Player
    {
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            throw new \InvalidArgumentException('El nombre es obligatorio.');
        }

        $player = Player::where('normalized_name', Player::normalize($name))->first();

        if (! $player) {
            $player = Player::create([
                'name'  => $name,
                'email' => filled($data['email'] ?? null) ? trim($data['email']) : null,
                'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            ]);
        }

        $team->players()->syncWithoutDetaching([$player->id]);

        return $player;
    }

    public function removePlayer(Team $team, Player $player): void
    {
        $team->players()->detach($player->id);
    }
}
