<?php

namespace App\Http\Requests\League;

use App\Http\Requests\Concerns\ResolvesRouteLeague;
use App\Modules\League\Models\LeagueRuleSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveLeagueRuleSectionRequest extends FormRequest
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
            'attached_to' => ['nullable', 'string', Rule::in(LeagueRuleSection::ATTACHABLE_SECTIONS)],
            'title' => ['required_without:attached_to', 'nullable', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }
}
