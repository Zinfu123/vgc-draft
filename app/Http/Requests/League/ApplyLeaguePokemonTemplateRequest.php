<?php

namespace App\Http\Requests\League;

use App\Http\Requests\Concerns\ResolvesRouteLeague;
use App\Modules\League\Models\LeaguePokemon;
use Illuminate\Foundation\Http\FormRequest;

class ApplyLeaguePokemonTemplateRequest extends FormRequest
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
            'confirm_replace' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            /** @var League $league */
            $league = $this->routeLeague();
            $hasPool = LeaguePokemon::query()->where('league_id', $league->id)->exists();
            if ($hasPool && ! $this->boolean('confirm_replace')) {
                $validator->errors()->add(
                    'confirm_replace',
                    'This league already has a Pokémon pool. You must confirm replacement to overwrite it.'
                );
            }
        });
    }
}
