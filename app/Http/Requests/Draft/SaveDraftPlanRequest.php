<?php

namespace App\Http\Requests\Draft;

use App\Modules\Draft\Models\DraftPlan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveDraftPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'league_pokemon_ids' => ['present', 'array', 'max:'.DraftPlan::MaxPokemonPerPlan],
            'league_pokemon_ids.*' => ['integer', 'distinct'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array{name: string, league_pokemon_ids: list<int>, notes: string|null}
     */
    public function planData(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'league_pokemon_ids' => array_values(array_map('intval', $this->validated('league_pokemon_ids') ?? [])),
            'notes' => $this->validated('notes'),
        ];
    }
}
