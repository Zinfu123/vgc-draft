<?php

namespace App\Http\Requests\League;

use App\Http\Requests\Concerns\ResolvesRouteLeague;
use App\Modules\League\Models\LeaguePokemon;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLeaguePokemonCostRequest extends FormRequest
{
    use ResolvesRouteLeague;

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $league = $this->routeLeague();
        $leaguePokemon = $this->route('leaguePokemon');
        if (! $leaguePokemon instanceof LeaguePokemon) {
            $leaguePokemon = LeaguePokemon::query()->findOrFail((int) $leaguePokemon);
        }

        if ((int) $leaguePokemon->league_id !== (int) $league->id) {
            return false;
        }

        return $user->can('admin', $league);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cost' => ['required', 'integer', 'min:0', 'max:999999'],
        ];
    }
}
