<?php

namespace App\Services\TeamRoundRobin;

use App\Models\Category;
use App\Models\Player;
use App\Models\TeamRosterEntry;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Str;

/**
 * Special import for team events: one player per row, with their team, category,
 * contact and a leader flag. Creates teams that don't exist, rosters players
 * into (team, category), and designates each team's leader. Categories must
 * already exist in the tournament (manager creates them first, with P/M).
 *
 * parse → preview → commit, mirroring the league importer shape.
 */
class TournamentTeamImportService
{
    private function canonicalHeader(string $raw): ?string
    {
        $h = strtolower(trim(Str::ascii($raw)));
        return match ($h) {
            'jugador', 'nombre', 'player', 'name'        => 'name',
            'equipo', 'team', 'escuadra'                 => 'team',
            'categoria', 'category', 'cat'               => 'category',
            'email', 'correo', 'e-mail', 'mail'          => 'email',
            'telefono', 'phone', 'tel', 'celular', 'cel' => 'phone',
            'lider', 'leader', 'capitan', 'captain'      => 'leader',
            default                                       => null,
        };
    }

    private function truthy(string $v): bool
    {
        return in_array(strtolower(trim(Str::ascii($v))), ['si', 'si ', 's', 'yes', 'y', '1', 'true', 'x', 'lider', 'capitan'], true);
    }

    /** @return array{rows: array, errors: string[], total: int} */
    public function parse(string $csvText): array
    {
        $rows = [];
        $errors = [];
        $lines = preg_split('/\r\n|\r|\n/', trim($csvText));
        if (empty($lines) || (count($lines) === 1 && trim($lines[0]) === '')) {
            return ['rows' => [], 'errors' => ['El archivo o texto está vacío.'], 'total' => 0];
        }

        $map = null;
        $lineNo = 0;
        foreach ($lines as $raw) {
            $lineNo++;
            if (trim($raw) === '') continue;
            $data = str_getcsv($raw);

            if ($map === null) {
                $map = [];
                foreach ($data as $i => $cell) {
                    if ($k = $this->canonicalHeader((string) $cell)) $map[$i] = $k;
                }
                $missing = array_diff(['name', 'team', 'category'], array_values($map));
                if (! empty($missing)) {
                    $pretty = ['name' => 'jugador', 'team' => 'equipo', 'category' => 'categoría'];
                    return ['rows' => [], 'errors' => [
                        'Faltan columnas requeridas: ' . implode(', ', array_map(fn ($m) => $pretty[$m], $missing))
                            . '. Encabezado esperado: jugador, equipo, categoría, email, teléfono, líder.',
                    ], 'total' => 0];
                }
                continue;
            }

            $get = function (string $key) use ($data, $map) {
                $idx = array_search($key, $map, true);
                return $idx === false ? '' : trim((string) ($data[$idx] ?? ''));
            };

            $name = $get('name');
            $team = $get('team');
            $cat = $get('category');
            if ($name === '' && $team === '' && $cat === '') continue;

            if ($name === '') { $errors[] = "Línea {$lineNo}: falta el jugador."; continue; }
            if ($team === '') { $errors[] = "Línea {$lineNo}: falta el equipo."; continue; }
            if ($cat === '')  { $errors[] = "Línea {$lineNo}: falta la categoría."; continue; }

            $rows[] = [
                'name'     => $name,
                'team'     => $team,
                'category' => $cat,
                'email'    => $get('email') ?: null,
                'phone'    => $get('phone') ?: null,
                'leader'   => $this->truthy($get('leader')),
            ];
        }

        return ['rows' => $rows, 'errors' => $errors, 'total' => count($rows)];
    }

    /** Map of category_key => Category for this tournament. */
    private function categoryIndex(Tournament $tournament): \Illuminate\Support\Collection
    {
        return $tournament->categories()->get()->keyBy(fn ($c) => Category::normalizeKey($c->name));
    }

    /** @return array{teams: array, new_categories: string[], categories: array, totals: array} */
    public function preview(Tournament $tournament, array $rows): array
    {
        $cats = $this->categoryIndex($tournament);
        $existingTeams = $tournament->teams()->with('rosterEntries')->get()
            ->keyBy(fn ($t) => Player::normalize($t->name));

        $teams = [];
        $newCats = [];  // catKey => display name (categories the import will create)
        $totals = ['teams' => 0, 'new_teams' => 0, 'players' => 0, 'to_add' => 0, 'already' => 0, 'leaders' => 0, 'new_categories' => 0];

        // Per-category meta for the "Categorías" tab: participating teams (T) and
        // the smallest per-team player count (to warn when P would need ≥2P players).
        $catMeta = $this->categoryMeta($rows);

        foreach ($rows as $row) {
            $catKey = Category::normalizeKey($row['category']);
            $category = $cats->get($catKey);              // null → will be created
            if (! $category && ! isset($newCats[$catKey])) {
                $newCats[$catKey] = $row['category'];
            }
            $catName = $category->name ?? $row['category'];

            $tKey = Player::normalize($row['team']);
            $existing = $existingTeams->get($tKey);
            if (! isset($teams[$tKey])) {
                $rosterSet = [];
                if ($existing) {
                    foreach ($existing->rosterEntries as $e) {
                        $rosterSet[$e->category_id][$e->player_id] = true;
                    }
                }
                $teams[$tKey] = [
                    'name' => $existing->name ?? $row['team'],
                    'exists' => (bool) $existing,
                    'leader' => null,
                    'categories' => [], // catName => [ [name,status], ... ]
                    'roster' => $rosterSet,
                    'seen' => [],
                ];
                if (! $existing) $totals['new_teams']++;
                $totals['teams']++;
            }

            $pNorm = Player::normalize($row['name']);
            $dedupeKey = $catKey . ':' . $pNorm;
            if (isset($teams[$tKey]['seen'][$dedupeKey])) {
                continue; // duplicate row within file
            }
            $teams[$tKey]['seen'][$dedupeKey] = true;

            $player = Player::where('normalized_name', $pNorm)->first();
            // A new category has no roster yet, so a player can't already be on it.
            $onRoster = $category && isset($teams[$tKey]['roster'][$category->id][$player->id ?? -1]);
            $status = $onRoster ? 'en_roster' : ($player ? 'existente' : 'nuevo');
            $teams[$tKey]['categories'][$catName][] = ['name' => $row['name'], 'status' => $status, 'leader' => $row['leader']];

            if ($onRoster) $totals['already']++; else $totals['to_add']++;
            $totals['players']++;

            if ($row['leader'] && $teams[$tKey]['leader'] === null) {
                $teams[$tKey]['leader'] = $row['name'];
                $totals['leaders']++;
            }
        }

        $totals['new_categories'] = count($newCats);

        $out = [];
        foreach ($teams as $t) {
            unset($t['roster'], $t['seen']);
            $out[] = $t;
        }

        // Build the per-category rows (with current P/M for existing categories).
        $categories = [];
        foreach ($catMeta as $key => $meta) {
            $existing = $cats->get($key);
            $categories[] = [
                'key'         => $key,
                'name'        => $meta['name'],
                'exists'      => (bool) $existing,
                'T'           => $meta['T'],
                'min_players' => $meta['min_players'],
                'P'           => $existing?->trr_pairs_per_team,
                'M'           => $existing?->trr_matches_per_pair,
            ];
        }
        usort($categories, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return [
            'teams' => $out,
            'new_categories' => array_values($newCats),
            'categories' => $categories,
            'totals' => $totals,
        ];
    }

    /**
     * Per-category meta from parsed rows: display name, T (distinct participating
     * teams), and the smallest per-team distinct-player count.
     * @return array<string, array{name:string, T:int, min_players:int}>
     */
    private function categoryMeta(array $rows): array
    {
        $acc = []; // catKey => ['name'=>, 'players'=>[teamKey=>[pNorm=>true]]]
        foreach ($rows as $row) {
            $ck = Category::normalizeKey($row['category']);
            $tk = Player::normalize($row['team']);
            $pn = Player::normalize($row['name']);
            if (! isset($acc[$ck])) {
                $acc[$ck] = ['name' => $row['category'], 'players' => []];
            }
            $acc[$ck]['players'][$tk][$pn] = true;
        }

        $out = [];
        foreach ($acc as $ck => $meta) {
            $min = null;
            foreach ($meta['players'] as $set) {
                $c = count($set);
                $min = $min === null ? $c : min($min, $c);
            }
            $out[$ck] = [
                'name' => $meta['name'],
                'T' => count($meta['players']),
                'min_players' => $min ?? 0,
            ];
        }
        return $out;
    }

    /** catKey => number of distinct participating teams (T), from parsed rows. */
    private function categoryTeamCounts(array $rows): array
    {
        $acc = [];
        foreach ($rows as $row) {
            $acc[Category::normalizeKey($row['category'])][Player::normalize($row['team'])] = true;
        }
        return array_map('count', $acc);
    }

    /**
     * @param array<string, array{pairs?:mixed, matches?:mixed}> $pmMap  P/M per category_key (from the preview form).
     * @return array{teams_created:int, categories_created:int, categories_configured:int, categories_invalid:int, players_added:int, players_already:int, leaders_set:int, rows:int}
     */
    public function commit(Tournament $tournament, array $rows, array $pmMap = []): array
    {
        $cats = $this->categoryIndex($tournament);
        $existingTeams = $tournament->teams()->get()->keyBy(fn ($t) => Player::normalize($t->name));
        $teamCounts = $this->categoryTeamCounts($rows);           // catKey => T
        $planner = new TeamRoundRobinPlanner();
        $pmDone = [];                                             // catKey => true (applied once)

        $r = ['teams_created' => 0, 'categories_created' => 0, 'categories_configured' => 0, 'categories_invalid' => 0, 'players_added' => 0, 'players_already' => 0, 'leaders_set' => 0, 'rows' => 0];
        $resolved = [];      // tKey => TournamentTeam
        $leaderSet = [];     // tKey => bool (leader already designated this run)

        foreach ($rows as $row) {
            $catKey = Category::normalizeKey($row['category']);
            $category = $cats->get($catKey);
            if (! $category) {
                // Create the category as team round-robin; the manager sets P/M after.
                $category = $tournament->categories()->create([
                    'name'   => $row['category'],
                    'format' => \App\Enums\CategoryFormat::TeamRoundRobin->value,
                ]);
                $cats->put($catKey, $category);
                $r['categories_created']++;
            }

            // Apply P/M from the preview form (once per category), validated by the planner.
            if (! isset($pmDone[$catKey]) && isset($pmMap[$catKey])) {
                $pmDone[$catKey] = true;
                $P = (int) ($pmMap[$catKey]['pairs'] ?? 0);
                $M = (int) ($pmMap[$catKey]['matches'] ?? 0);
                if ($P >= 1 && $M >= 1) {
                    $T = $teamCounts[$catKey] ?? 0;
                    if ($T >= 2 && $planner->validate($T, $P, $M)['valid']) {
                        $category->update(['trr_pairs_per_team' => $P, 'trr_matches_per_pair' => $M]);
                        $r['categories_configured']++;
                    } else {
                        $r['categories_invalid']++;   // left unconfigured; manager fixes in the category
                    }
                }
            }

            $tKey = Player::normalize($row['team']);
            if (! isset($resolved[$tKey])) {
                $team = $existingTeams->get($tKey);
                if (! $team) {
                    $team = $tournament->teams()->create([
                        'name' => $row['team'],
                        'leader_token' => TournamentTeam::newToken(),
                        'is_active' => true,
                    ]);
                    $r['teams_created']++;
                }
                $resolved[$tKey] = $team;
            }
            $team = $resolved[$tKey];

            // Resolve/create player (system-wide dedupe by normalized name).
            $pNorm = Player::normalize($row['name']);
            $player = Player::where('normalized_name', $pNorm)->first();
            if (! $player) {
                $player = Player::create([
                    'name'  => $row['name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                ]);
            }

            // Roster entry (team, category, player), idempotent.
            $existed = TeamRosterEntry::where('tournament_team_id', $team->id)
                ->where('category_id', $category->id)
                ->where('player_id', $player->id)
                ->exists();
            if ($existed) {
                $r['players_already']++;
            } else {
                TeamRosterEntry::create([
                    'tournament_team_id' => $team->id,
                    'category_id' => $category->id,
                    'player_id' => $player->id,
                ]);
                $r['players_added']++;
            }

            // Leader designation — first leader row per team wins.
            if ($row['leader'] && empty($leaderSet[$tKey])) {
                $team->update([
                    'leader_name'  => $row['name'],
                    'leader_email' => $row['email'] ?: $team->leader_email,
                    'leader_phone' => $row['phone'] ?: $team->leader_phone,
                    'leader_token' => $team->leader_token ?: TournamentTeam::newToken(),
                ]);
                $leaderSet[$tKey] = true;
                $r['leaders_set']++;
            }

            $r['rows']++;
        }

        return $r;
    }
}
