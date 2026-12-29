<?php

namespace App\Http\Requests\Category;

use App\Enums\CategoryFormat;
use App\Enums\CategoryPlayFormat;
use App\Services\TeamRoundRobin\TeamPlayerPlanner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isManager() || $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'format' => ['required', new Enum(CategoryFormat::class)],
            'play_format' => ['required', new Enum(CategoryPlayFormat::class)],
            'group_format' => ['nullable', new Enum(\App\Enums\GroupFormat::class)],
            'mexicano_pairing' => ['nullable', new Enum(\App\Enums\MexicanoPairing::class)],
            'preferred_group_size' => ['required', 'integer', 'in:3,4'],
            'advance_per_group' => ['nullable', 'integer', 'min:1', 'max:5'],
            'extra_qualifiers' => ['nullable', 'integer', 'min:0', 'max:16'],
            'bracket_seeding' => ['nullable', new Enum(\App\Enums\BracketSeeding::class)],
            'min_pairs' => ['nullable', 'integer', 'min:0'],
            'max_pairs' => ['nullable', 'integer', 'min:1', 'gte:min_pairs'],

            // Team *player* format config (only when that format is chosen).
            'trr_players_per_team' => ['nullable', 'required_if:format,team_round_robin', 'integer', 'min:2', 'max:64'],
            'tiers' => ['nullable', 'required_if:format,team_round_robin', 'array', 'min:1', 'max:20'],
            'tiers.*.points' => ['required_with:tiers', 'integer', 'min:1', 'max:999'],
            'tiers.*.count' => ['required_with:tiers', 'integer', 'min:1', 'max:99'],
            'tiers.*.label' => ['nullable', 'string', 'max:60'],

            'price_centavos' => ['required', 'integer', 'min:0'],
            'has_third_place' => ['nullable', 'boolean'],
            'public_hidden' => ['boolean'],
            'whatsapp_group_url' => ['nullable', 'url', 'starts_with:https://chat.whatsapp.com/'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($this->input('format') !== CategoryFormat::TeamRoundRobin->value) {
                return;
            }

            // Active team count (T) comes from the tournament, same as before.
            $tournament = $this->route('tournament');
            $T = $tournament instanceof \App\Models\Tournament
                ? $tournament->teams()->where('is_active', true)->count()
                : 0;

            if ($T < 2) {
                $v->errors()->add('format', 'El modo por equipos necesita al menos 2 equipos activos. Agrega equipos antes de crear la categoría.');
                return;
            }

            $J = (int) $this->input('trr_players_per_team');
            $tiers = $this->input('tiers', []);
            if ($J < 2 || ! is_array($tiers) || count($tiers) === 0) {
                return; // required_if / required_with already flag the empties
            }

            // Distinct point values — one bucket per value.
            $points = array_map(fn ($row) => (int) ($row['points'] ?? 0), $tiers);
            if (count($points) !== count(array_unique($points))) {
                $v->errors()->add('tiers', 'Cada entrada debe tener un valor de puntos distinto.');
                return;
            }

            // Feasibility at config time is the HOMOGENEOUS case (every player
            // eligible for every tier); per-player eligibility (Phase 3) can only
            // make a tier stricter, and the leader-side validator catches that.
            $spec = [
                'T' => $T,
                'J' => $J,
                'tiers' => array_map(fn ($row) => [
                    'points' => (int) ($row['points'] ?? 0),
                    'count' => (int) ($row['count'] ?? 0),
                ], array_values($tiers)),
            ];

            $res = (new TeamPlayerPlanner())->validate($spec);
            if (! $res['valid']) {
                $v->errors()->add('tiers', $res['reason']);
            }
        });
    }

    protected function prepareForValidation(): void
    {
        // An unchecked checkbox doesn't submit, so coerce it to a real boolean.
        $this->merge([
            'public_hidden' => $this->boolean('public_hidden'),
        ]);

        // Drop blank tier rows (e.g. a repeater row the manager cleared) before
        // validation so empties don't trip required_with.
        if (is_array($this->input('tiers'))) {
            $clean = array_values(array_filter(
                $this->input('tiers'),
                fn ($row) => is_array($row)
                    && ($row['points'] ?? '') !== ''
                    && ($row['count'] ?? '') !== '',
            ));
            $this->merge(['tiers' => $clean]);
        }
    }

    public function messages(): array
    {
        return [
            'preferred_group_size.in' => 'El tamaño de grupo preferido debe ser 3 o 4.',
            'max_pairs.gte' => 'El cupo máximo no puede ser menor al mínimo.',
            'whatsapp_group_url.starts_with' => 'El enlace debe ser un grupo de WhatsApp válido.',
            'trr_players_per_team.required_if' => 'Indica cuántos jugadores por equipo (J).',
            'trr_players_per_team.min' => 'Se necesitan al menos 2 jugadores por equipo.',
            'tiers.required_if' => 'Agrega al menos una entrada de puntos.',
            'tiers.*.points.required_with' => 'Falta el valor de puntos de una entrada.',
            'tiers.*.count.required_with' => 'Falta la cantidad de partidos de una entrada.',
        ];
    }
}
