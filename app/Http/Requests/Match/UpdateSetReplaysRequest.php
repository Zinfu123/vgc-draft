<?php

namespace App\Http\Requests\Match;

use App\Http\Requests\Concerns\AuthorizesSetReplayManager;
use App\Modules\Matches\Models\Set;
use App\Modules\Pokepaste\Services\SetReplayUrlDuplicateChecker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSetReplaysRequest extends FormRequest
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
            'replay1' => ['nullable', 'url', 'max:500'],
            'replay2' => ['nullable', 'url', 'max:500'],
            'replay3' => ['nullable', 'url', 'max:500'],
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

            $messages = app(SetReplayUrlDuplicateChecker::class)->validateSubmission(
                $set,
                [
                    $this->input('replay1'),
                    $this->input('replay2'),
                    $this->input('replay3'),
                ]
            );

            foreach ($messages as $message) {
                $validator->errors()->add('replay1', $message);
            }
        });
    }
}
