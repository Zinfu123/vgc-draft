<?php

namespace App\Http\Requests\MatchPrep;

use App\Http\Requests\Concerns\ResolvesRouteSet;
use App\Modules\Teams\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMatchPrepShareRequest extends FormRequest
{
    use ResolvesRouteSet;

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $set = $this->routeSet();

        return Team::query()
            ->where('user_id', $user->id)
            ->where('league_id', $set->league_id)
            ->whereIn('id', [(int) $set->team1_id, (int) $set->team2_id])
            ->exists();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'share_enabled' => ['required', 'boolean'],
            'regenerate_uuid' => ['sometimes', 'boolean'],
        ];
    }
}
