<?php

namespace App\Http\Requests\League;

use App\Http\Requests\Concerns\ResolvesRouteLeague;
use Illuminate\Foundation\Http\FormRequest;

class SaveLeaguePoolBuilderRequest extends FormRequest
{
    use ResolvesRouteLeague;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('admin', $this->routeLeague());
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rows' => ['present', 'array', 'max:3000'],
            'rows.*.pokedex_id' => ['required', 'integer', 'min:1', 'distinct'],
            'rows.*.cost' => ['required', 'integer', 'min:0', 'max:999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rows.max' => 'A pool can have at most 3000 Pokémon.',
            'rows.*.pokedex_id.distinct' => 'Each Pokémon can only appear once in the pool.',
            'rows.*.cost.integer' => 'Every cost must be a whole number.',
            'rows.*.cost.min' => 'Costs cannot be negative.',
            'rows.*.cost.required' => 'Every Pokémon in the pool needs a cost.',
        ];
    }
}
