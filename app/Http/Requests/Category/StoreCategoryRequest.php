<?php

namespace App\Http\Requests\Category;

use App\Enums\CategoryFormat;
use App\Enums\CategoryPlayFormat;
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
            // Team round-robin config (only when that format is chosen).
            'trr_pairs_per_team' => ['nullable', 'required_if:format,team_round_robin', 'integer', 'min:1', 'max:64'],
            'trr_matches_per_pair' => ['nullable', 'required_if:format,team_round_robin', 'integer', 'min:1'],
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
            $tournament = $this->route('tournament');
            $T = $tournament instanceof \App\Models\Tournament
                ? $tournament->teams()->where('is_active', true)->count()
                : 0;

            if ($T < 2) {
                $v->errors()->add('format', 'El modo por equipos necesita al menos 2 equipos activos. Agrega equipos antes de crear la categoría.');
                return;
            }

            $P = (int) $this->input('trr_pairs_per_team');
            $M = (int) $this->input('trr_matches_per_pair');
            if ($P < 1 || $M < 1) {
                return; // required_if already flags the empties
            }

            $res = (new \App\Services\TeamRoundRobin\TeamRoundRobinPlanner())->validate($T, $P, $M);
            if (! $res['valid']) {
                $v->errors()->add('trr_matches_per_pair', $res['reason']);
            }
        });
    }

    protected function prepareForValidation(): void
    {
        // An unchecked checkbox doesn't submit, so coerce it to a real boolean —
        // this makes unchecking "ocultar" actually persist (true → false).
        $this->merge([
            'public_hidden' => $this->boolean('public_hidden'),
        ]);
    }

    public function messages(): array
    {
        return [
            'preferred_group_size.in' => 'El tamaño de grupo preferido debe ser 3 o 4.',
            'max_pairs.gte' => 'El cupo máximo no puede ser menor al mínimo.',
            'whatsapp_group_url.starts_with' => 'El enlace debe ser un grupo de WhatsApp válido.',
        ];
    }
}
