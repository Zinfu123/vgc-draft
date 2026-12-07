<?php

namespace App\Http\Requests\PoolTemplate;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Snapshot a league's Pokémon pool as a site-wide pool template (site admins only).
 */
class CopyPoolTemplateFromLeagueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-pool-templates') ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'league_id' => ['required', 'integer', 'exists:leagues,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash'],
            'version_group_id' => ['nullable', 'integer', 'exists:version_groups,id'],
            'replace' => ['boolean'],
            'publish' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'league_id.exists' => 'No league has that ID.',
            'slug.alpha_dash' => 'The slug may only contain letters, numbers, dashes and underscores.',
        ];
    }
}
