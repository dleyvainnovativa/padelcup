<?php

namespace App\Services\TeamRoundRobin;

use App\Models\Category;
use App\Models\CategoryPointTier;
use App\Models\Player;
use App\Models\TeamRosterEntry;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Str;

/**
 * Special import for the team *player* format: one player per row, with their
 * team, category, contact, a leader flag and optional per-player point-tier
 * ELIGIBILITY. Creates teams/categories that don't exist, rosters players into
 * (team, category), designates leaders, and (via the preview form) sets each
 * category's J + points schedule, validated by TeamPlayerPlanner.
 *
 * parse → preview → commit, mirroring the league importer shape.
 */
class TournamentTeamImportService
{
    private function canonicalHeader(string $raw): ?string
    {
        $h = strtolower(trim(Str::ascii($raw)));
        return match ($h) {
            'jugador', 'nombre', 'player', 'name'                   => 'name',
            'equipo', 'team', 'escuadra'                            => 'team',
            'categoria', 'category', 'cat'                          => 'category',
            'email', 'correo', 'e-mail', 'mail'                     => 'email',
            'telefono', 'phone', 'tel', 'celular', 'cel'            => 'phone',
            'lider', 'leader', 'capitan', 'captain'                 => 'leader',
            'elegibilidad', 'puntos', 'valores', 'tiers', 'puntajes' => 'eligibility',
            default                                                  => null,
        };
    }

    private function truthy(string $v): bool
    {
        return in_array(strtolower(trim(Str::ascii($v))), ['si', 'si ', 's', 'yes', 'y', '1', 'true', 'x', 'lider', 'capitan'], true);
    }

    /**
     * Parse an eligibility cell into a list of integer point values. Accepts
     * ";", "/", "|" or whitespace as separators (not comma — that's the CSV
     * delimiter). Empty → null (meaning: eligible for every tier).
     *
     * @return int[]|null
     */
    private function parseEligibility(string $v): ?array
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        $parts = preg_split('/[;\/|\s]+/', $v, -1, PREG_SPLIT_NO_EMPTY);
        $vals = [];
        foreach ($parts as $p) {
            if (is_numeric($p)) {
                $vals[] = (int) $p;
            }
        }
        $vals = array_values(array_unique($vals));
        return empty($vals) ? null : $vals;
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
                            . '. Encabezado esperado: jugador, equipo, categoría, email, teléfono, líder, elegibilidad.',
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
                'name'        => $name,
                'team'        => $team,
                'category'    => $cat,
                'email'       => $get('email') ?: null,
                'phone'       => $get('phone') ?: null,
                'leader'      => $this->truthy($get('leader')),
                'eligibility' => $this->parseEligibility($get('eligibility')),  // int[]|null (point values)
            ];
        }

        return ['rows' => $rows, 'errors' => $errors, 'total' => count($rows)];
    }

    /** Map of category_key => Category (with pointTiers) for this tournament. */
    private function categoryIndex(Tournament $tournament): \Illuminate\Support\Collection
    {
        return $tournament->categories()->with('pointTiers')->get()
            ->keyBy(fn ($c) => Category::normalizeKey($c->name));
    }

    /** @return array{teams: array, new_categories: string[], categories: array, totals: array} */
    public function preview(Tournament $tournament, array $rows): array
    {
        $cats = $this->categoryIndex($tournament);
        $existingTeams = $tournament->teams()->with('rosterEntries')->get()
            ->keyBy(fn ($t) => Player::normalize($t->name));

        $teams = [];
        $newCats = [];
        $totals = ['teams' => 0, 'new_teams' => 0, 'players' => 0, 'to_add' => 0, 'already' => 0, 'leaders' => 0, 'new_categories' => 0, 'with_eligibility' => 0];

        $catMeta = $this->categoryMeta($rows);

        foreach ($rows as $row) {
            $catKey = Category::normalizeKey($row['category']);
            $category = $cats->get($catKey);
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
                    'categories' => [],
                    'roster' => $rosterSet,
                    'seen' => [],
                ];
                if (! $existing) $totals['new_teams']++;
                $totals['teams']++;
            }

            $pNorm = Player::normalize($row['name']);
            $dedupeKey = $catKey . ':' . $pNorm;
            if (isset($teams[$tKey]['seen'][$dedupeKey])) {
                continue;
            }
            $teams[$tKey]['seen'][$dedupeKey] = true;

            $player = Player::where('normalized_name', $pNorm)->first();
            $onRoster = $category && isset($teams[$tKey]['roster'][$category->id][$player->id ?? -1]);
            $status = $onRoster ? 'en_roster' : ($player ? 'existente' : 'nuevo');
            $teams[$tKey]['categories'][$catName][] = [
                'name' => $row['name'],
                'status' => $status,
                'leader' => $row['leader'],
                'eligibility' => $row['eligibility'],      // int[]|null (point values)
            ];

            if ($onRoster) $totals['already']++; else $totals['to_add']++;
            if ($row['eligibility'] !== null) $totals['with_eligibility']++;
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

        // Per-category config rows: current J + schedule for existing categories.
        $categories = [];
        foreach ($catMeta as $key => $meta) {
            $existing = $cats->get($key);
            $tiers = $existing
                ? $existing->pointTiers->map(fn ($t) => ['points' => (int) $t->points, 'count' => (int) $t->matches_per_player])->values()->all()
                : [];
            $categories[] = [
                'key'         => $key,
                'name'        => $meta['name'],
                'exists'      => (bool) $existing,
                'T'           => $meta['T'],
                'min_players' => $meta['min_players'],
                'J'           => $existing?->trr_players_per_team,
                'tiers'       => $tiers,
                'configured'  => $existing && $existing->trr_players_per_team && count($tiers) > 0,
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
     * @return array<string, array{name:string, T:int, min_players:int}>
     */
    private function categoryMeta(array $rows): array
    {
        $acc = [];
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

    /** catKey => number of distinct participating teams (T). */
    private function categoryTeamCounts(array $rows): array
    {
        $acc = [];
        foreach ($rows as $row) {
            $acc[Category::normalizeKey($row['category'])][Player::normalize($row['team'])] = true;
        }
        return array_map('count', $acc);
    }

    /**
     * @param array<string, array{J?:mixed, tiers?:array}> $cfgMap  per category_key, from the preview form.
     * @return array{teams_created:int, categories_created:int, categories_configured:int, categories_invalid:int, players_added:int, players_already:int, leaders_set:int, eligibility_set:int, rows:int}
     */
    public function commit(Tournament $tournament, array $rows, array $cfgMap = []): array
    {
        $cats = $this->categoryIndex($tournament);
        $existingTeams = $tournament->teams()->get()->keyBy(fn ($t) => Player::normalize($t->name));
        $teamCounts = $this->categoryTeamCounts($rows);
        $planner = new TeamPlayerPlanner();
        $cfgDone = [];

        $r = ['teams_created' => 0, 'categories_created' => 0, 'categories_configured' => 0, 'categories_invalid' => 0, 'players_added' => 0, 'players_already' => 0, 'leaders_set' => 0, 'eligibility_set' => 0, 'rows' => 0];
        $resolved = [];
        $leaderSet = [];

        foreach ($rows as $row) {
            $catKey = Category::normalizeKey($row['category']);
            $category = $cats->get($catKey);
            if (! $category) {
                $category = $tournament->categories()->create([
                    'name'   => $row['category'],
                    'format' => \App\Enums\CategoryFormat::TeamRoundRobin->value,
                ]);
                $category->setRelation('pointTiers', collect());
                $cats->put($catKey, $category);
                $r['categories_created']++;
            }

            // Apply J + schedule from the preview form (once per category), validated.
            if (! isset($cfgDone[$catKey]) && isset($cfgMap[$catKey])) {
                $cfgDone[$catKey] = true;
                $applied = $this->applyCategoryConfig($planner, $category, $cfgMap[$catKey], $teamCounts[$catKey] ?? 0);
                if ($applied === true) {
                    $r['categories_configured']++;
                    $category->load('pointTiers');
                    $cats->put($catKey, $category);
                } elseif ($applied === false) {
                    $r['categories_invalid']++;
                }
                // null = nothing submitted for this category; leave as-is.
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

            $pNorm = Player::normalize($row['name']);
            $player = Player::where('normalized_name', $pNorm)->first();
            if (! $player) {
                $player = Player::create([
                    'name'  => $row['name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                ]);
            }

            // Roster entry (team, category, player), idempotent — keep the model.
            $entry = TeamRosterEntry::firstOrNew([
                'tournament_team_id' => $team->id,
                'category_id' => $category->id,
                'player_id' => $player->id,
            ]);
            if ($entry->exists) {
                $r['players_already']++;
            } else {
                $entry->save();
                $r['players_added']++;
            }

            // Per-player eligibility: map listed point values → this category's
            // tier ids. Only when the row explicitly provided eligibility.
            if ($row['eligibility'] !== null) {
                $tierIds = $category->pointTiers
                    ->whereIn('points', $row['eligibility'])
                    ->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
                if (! empty($tierIds)) {
                    $entry->pointTiers()->sync($tierIds);
                    $r['eligibility_set']++;
                }
            }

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

    /**
     * Apply a category's J + tier schedule from the preview form. Returns true
     * (applied), false (invalid — left as-is), or null (nothing submitted).
     */
    private function applyCategoryConfig(TeamPlayerPlanner $planner, Category $category, array $cfg, int $T): ?bool
    {
        $J = (int) ($cfg['J'] ?? 0);
        $tiersIn = [];
        foreach ((array) ($cfg['tiers'] ?? []) as $row) {
            $pts = (int) ($row['points'] ?? 0);
            $cnt = (int) ($row['count'] ?? 0);
            if ($pts >= 1 && $cnt >= 1) {
                $tiersIn[] = ['points' => $pts, 'count' => $cnt];
            }
        }

        if ($J < 2 && empty($tiersIn)) {
            return null; // nothing to apply
        }

        // Distinct point values only.
        $pointVals = array_map(fn ($t) => $t['points'], $tiersIn);
        if (count($pointVals) !== count(array_unique($pointVals))) {
            return false;
        }

        if ($J < 2 || empty($tiersIn) || $T < 2) {
            return false;
        }

        $spec = ['T' => $T, 'J' => $J, 'tiers' => $tiersIn];
        if (! $planner->validate($spec)['valid']) {
            return false;
        }

        $category->update(['trr_players_per_team' => $J]);
        // Replace the schedule.
        CategoryPointTier::where('category_id', $category->id)->delete();
        foreach ($tiersIn as $i => $t) {
            CategoryPointTier::create([
                'category_id' => $category->id,
                'points' => $t['points'],
                'matches_per_player' => $t['count'],
                'sort_order' => $i,
            ]);
        }

        return true;
    }
}
