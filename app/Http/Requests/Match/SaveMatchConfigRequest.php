<?php

namespace App\Http\Requests\Match;

use App\Http\Requests\Concerns\ResolvesRouteLeague;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create or update a league's match config (league admins only).
 */
class SaveMatchConfigRequest extends FormRequest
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
            'number_of_pools' => ['required', 'integer', 'min:1', 'max:16'],
            'frequency_type' => ['required', 'integer', 'in:1,2,3,4'],
            'frequency_value' => ['nullable', 'required_if:frequency_type,4', 'integer', 'min:1', 'max:60'],
            'require_team_match_pokepaste_before_results' => ['sometimes', 'boolean'],
            'require_replays_before_results' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'number_of_pools.min' => 'A league needs at least one pool.',
            'frequency_type.in' => 'Choose daily, weekly, single day or custom.',
            'frequency_value.required_if' => 'Enter how many days each round lasts for a custom schedule.',
        ];
    }
}
