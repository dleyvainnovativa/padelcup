<?php

namespace App\Services\League;

use App\Models\Jornada;
use App\Models\JornadaAvailability;
use App\Models\LeaguePair;
use App\Models\Player;
use App\Models\Team;

/**
 * The per-jornada submission a team leader makes: availability for each roster
 * player, and the pairs (with a free-text category). Shared validation lives
 * here so the leader portal stays thin.
 */
class JornadaSubmissionService
{
    /**
     * Upsert availability for a team's roster players on the jornada's days.
     * $input shape: [ player_id => [ 'Y-m-d' => ['off'=>'1'?, 'from'=>'HH:MM', 'until'=>'HH:MM'] ] ]
     * Rules per (player, day): off → unavailable row; from set → window row;
     * neither → delete the row (unrestricted).
     */
    public function saveAvailability(Jornada $jornada, Team $team, array $input): void
    {
        $days = $jornada->days();
        $rosterIds = $team->players()->pluck('players.id')->all();
        $players = Player::whereIn('id', $rosterIds)->get(['id', 'name', 'normalized_name']);

        foreach ($players as $player) {
            $norm = $player->normalized_name;
            $perDay = $input[$player->id] ?? [];

            foreach ($days as $day) {
                $cell = $perDay[$day] ?? [];
                $off = ! empty($cell['off']);
                $from = $this->time($cell['from'] ?? null);
                $until = $this->time($cell['until'] ?? null);

                $key = ['jornada_id' => $jornada->id, 'normalized_name' => $norm, 'day' => $day];

                if ($off) {
                    JornadaAvailability::updateOrCreate($key, [
                        'unavailable' => true, 'earliest_time' => null, 'latest_time' => null,
                    ]);
                } elseif ($from !== null) {
                    JornadaAvailability::updateOrCreate($key, [
                        'unavailable' => false, 'earliest_time' => $from, 'latest_time' => $until,
                    ]);
                } else {
                    JornadaAvailability::where($key)->delete();
                }
            }
        }
    }

    /**
     * Create a pair for the jornada. Validates roster membership, distinct
     * players, and that neither player is already in another pair this jornada
     * for this team. Returns [pair|null, error|null].
     */
    public function addPair(Jornada $jornada, Team $team, ?int $p1, ?int $p2, ?string $category): array
    {
        if (! $p1) {
            return [null, 'Selecciona al menos un jugador.'];
        }
        if ($p2 && $p1 === $p2) {
            return [null, 'Una pareja necesita dos jugadores distintos.'];
        }

        $rosterIds = $team->players()->pluck('players.id')->all();
        foreach (array_filter([$p1, $p2]) as $pid) {
            if (! in_array($pid, $rosterIds, true)) {
                return [null, 'Los jugadores deben estar en el roster del equipo.'];
            }
        }

        $taken = LeaguePair::where('jornada_id', $jornada->id)->where('team_id', $team->id)->get()
            ->flatMap(fn (LeaguePair $lp) => $lp->playerIds())->unique()->all();
        foreach (array_filter([$p1, $p2]) as $pid) {
            if (in_array($pid, $taken, true)) {
                return [null, 'Un jugador ya está en otra pareja de esta jornada.'];
            }
        }

        $pair = LeaguePair::create([
            'jornada_id'     => $jornada->id,
            'team_id'        => $team->id,
            'player1_id'     => $p1,
            'player2_id'     => $p2 ?: null,
            'category_label' => $category ? trim($category) : null,
        ]);

        return [$pair, null];
    }

    public function removePair(LeaguePair $pair): void
    {
        $pair->delete();
    }

    private function time(?string $v): ?string
    {
        $v = trim((string) $v);
        return preg_match('/^\d{1,2}:\d{2}$/', $v) ? $v : null;
    }
}
