<?php

namespace App\Services\League;

use App\Models\League;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Support\Str;

/**
 * Bulk import of teams + rosters into a league from a CSV/XLSX (one player per
 * row). Mirrors the tournament importer's parse → preview → commit shape.
 *
 * Expected columns (accent/alias tolerant): equipo, región, jugador, email,
 * teléfono. Only `equipo` and `jugador` are required. Teams are matched to the
 * league by normalized name (created if missing); players are matched across
 * the whole system by normalized name via RosterService (never duplicated).
 */
class LeagueImportService
{
    public function __construct(private RosterService $roster) {}

    /** Map a raw header cell to a canonical key, tolerating accents/aliases. */
    private function canonicalHeader(string $raw): ?string
    {
        $h = trim(Str::ascii($raw));
        $h = strtolower($h);

        return match ($h) {
            'equipo', 'team', 'escuadra'           => 'team',
            'region', 'zona', 'alcance'            => 'region',
            'jugador', 'nombre', 'player', 'name'  => 'name',
            'email', 'correo', 'e-mail', 'mail'    => 'email',
            'telefono', 'phone', 'tel', 'celular', 'cel' => 'phone',
            default                                 => null,
        };
    }

    /**
     * Parse CSV text into normalized rows.
     * @return array{rows: array<int,array>, errors: array<int,string>, total: int}
     */
    public function parse(string $csvText): array
    {
        $rows = [];
        $errors = [];

        $lines = preg_split('/\r\n|\r|\n/', trim($csvText));
        if (empty($lines) || (count($lines) === 1 && trim($lines[0]) === '')) {
            return ['rows' => [], 'errors' => ['El archivo o texto está vacío.'], 'total' => 0];
        }

        $map = null;   // column index => canonical key
        $lineNo = 0;

        foreach ($lines as $rawLine) {
            $lineNo++;
            if (trim($rawLine) === '') continue;

            $data = str_getcsv($rawLine);

            if ($map === null) {
                $map = [];
                foreach ($data as $i => $cell) {
                    $key = $this->canonicalHeader((string) $cell);
                    if ($key !== null) $map[$i] = $key;
                }
                $present = array_values($map);
                $missing = array_diff(['team', 'name'], $present);
                if (! empty($missing)) {
                    $pretty = ['team' => 'equipo', 'name' => 'jugador'];
                    return ['rows' => [], 'errors' => [
                        'Faltan columnas requeridas: '
                            . implode(', ', array_map(fn ($m) => $pretty[$m], $missing))
                            . '. Encabezado esperado: equipo, región, jugador, email, teléfono.',
                    ], 'total' => 0];
                }
                continue;
            }

            $get = function (string $key) use ($data, $map) {
                $idx = array_search($key, $map, true);
                if ($idx === false) return '';
                return trim((string) ($data[$idx] ?? ''));
            };

            $team = $get('team');
            $name = $get('name');

            if ($team === '' && $name === '') continue; // blank row

            if ($team === '') {
                $errors[] = "Línea {$lineNo}: falta el equipo.";
                continue;
            }
            if ($name === '') {
                $errors[] = "Línea {$lineNo}: falta el nombre del jugador.";
                continue;
            }

            $rows[] = [
                'team'   => $team,
                'region' => $get('region') ?: null,
                'name'   => $name,
                'email'  => $get('email') ?: null,
                'phone'  => $get('phone') ?: null,
            ];
        }

        return ['rows' => $rows, 'errors' => $errors, 'total' => count($rows)];
    }

    /**
     * Preview what a commit would do, grouped by team, without writing anything.
     * @return array{teams: array<int,array>, totals: array<string,int>}
     */
    public function preview(League $league, array $rows): array
    {
        // Existing teams in this league, keyed by normalized name.
        $existingTeams = $league->teams()->with('players:id,normalized_name')->get()
            ->keyBy(fn ($t) => Player::normalize($t->name));

        $teams = [];       // normKey => preview struct
        $totals = ['teams' => 0, 'new_teams' => 0, 'players' => 0, 'to_add' => 0, 'already' => 0, 'dupes' => 0];

        foreach ($rows as $row) {
            $tKey = Player::normalize($row['team']);
            $existing = $existingTeams->get($tKey);

            if (! isset($teams[$tKey])) {
                $rosterNorms = $existing
                    ? $existing->players->pluck('normalized_name')->filter()->flip()
                    : collect();
                $teams[$tKey] = [
                    'name'       => $existing->name ?? $row['team'],
                    'region'     => $existing->region ?? $row['region'],
                    'exists'     => (bool) $existing,
                    'players'    => [],
                    'roster'     => $rosterNorms,   // normalized names already on roster
                    'seen'       => [],             // within-file dedupe
                    'to_add'     => 0,
                    'already'    => 0,
                ];
            }

            $pNorm = Player::normalize($row['name']);

            if (isset($teams[$tKey]['seen'][$pNorm])) {
                $teams[$tKey]['players'][] = ['name' => $row['name'], 'status' => 'duplicado'];
                $totals['dupes']++;
                continue;
            }
            $teams[$tKey]['seen'][$pNorm] = true;

            if ($teams[$tKey]['roster']->has($pNorm)) {
                $teams[$tKey]['players'][] = ['name' => $row['name'], 'status' => 'en_roster'];
                $teams[$tKey]['already']++;
                $totals['already']++;
            } else {
                $existsInSystem = Player::where('normalized_name', $pNorm)->exists();
                $teams[$tKey]['players'][] = [
                    'name'   => $row['name'],
                    'status' => $existsInSystem ? 'existente' : 'nuevo',
                ];
                $teams[$tKey]['to_add']++;
                $totals['to_add']++;
            }
            $totals['players']++;
        }

        // Finalize: drop internal helpers, compute team totals.
        $out = [];
        foreach ($teams as $t) {
            if (! $t['exists']) $totals['new_teams']++;
            $totals['teams']++;
            unset($t['roster'], $t['seen']);
            $out[] = $t;
        }

        return ['teams' => $out, 'totals' => $totals];
    }

    /**
     * Apply the import: create missing teams, roster every player (deduped).
     * @return array{teams_created:int, teams_existing:int, players_added:int, players_already:int, rows:int}
     */
    public function commit(League $league, array $rows): array
    {
        $result = ['teams_created' => 0, 'teams_existing' => 0, 'players_added' => 0, 'players_already' => 0, 'rows' => 0];

        $existingTeams = $league->teams()->get()->keyBy(fn ($t) => Player::normalize($t->name));
        $resolved = [];        // normKey => Team
        $rosterIds = [];       // normKey => array of player ids already linked (pre-import + as we add)

        foreach ($rows as $row) {
            $tKey = Player::normalize($row['team']);

            if (! isset($resolved[$tKey])) {
                $team = $existingTeams->get($tKey);
                if ($team) {
                    $result['teams_existing']++;
                } else {
                    $team = $league->teams()->create([
                        'name'         => $row['team'],
                        'region'       => $row['region'],
                        'leader_token' => Team::newToken(),
                        'is_active'    => true,
                    ]);
                    $result['teams_created']++;
                }
                $resolved[$tKey] = $team;
                $rosterIds[$tKey] = $team->players()->pluck('players.id')->all();
            }

            $team = $resolved[$tKey];

            $player = $this->roster->addPlayer($team, [
                'name'  => $row['name'],
                'email' => $row['email'],
                'phone' => $row['phone'],
            ]);

            if (in_array($player->id, $rosterIds[$tKey], true)) {
                $result['players_already']++;
            } else {
                $result['players_added']++;
                $rosterIds[$tKey][] = $player->id;
            }

            $result['rows']++;
        }

        return $result;
    }
}
