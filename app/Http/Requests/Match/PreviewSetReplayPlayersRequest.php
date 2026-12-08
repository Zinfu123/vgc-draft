<?php

namespace App\Http\Requests\Match;

use App\Http\Requests\Concerns\AuthorizesSetReplayManager;
use App\Modules\Matches\Models\Set;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PreviewSetReplayPlayersRequest extends FormRequest
{
    use AuthorizesSetReplayManager;

    public function authorize(): bool
    {
        return $this->userCanManageSetReplays();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'set_id' => ['required', 'integer', 'exists:sets,id'],
            'replay_slot' => ['required', 'integer', 'in:1,2,3'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $set = Set::query()->find((int) $this->input('set_id'));
            if ($set === null) {
                return;
            }

            $slot = (int) $this->input('replay_slot');
            $url = match ($slot) {
                1 => $set->replay1,
                2 => $set->replay2,
                3 => $set->replay3,
                default => null,
            };

            if ($url === null || trim((string) $url) === '') {
                $validator->errors()->add('replay_slot', 'No replay URL saved for this game.');
            }
        });
    }
}
