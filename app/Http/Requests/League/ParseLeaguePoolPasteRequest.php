<?php

namespace App\Http\Requests\League;

use App\Modules\League\Models\League;
use Illuminate\Foundation\Http\FormRequest;

class ParseLeaguePoolPasteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $league = $this->route('league');

        return $user !== null && $league instanceof League && $user->can('admin', $league);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:200000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'text.required' => 'Paste at least one line, like "Iron Hands, 15".',
            'text.max' => 'That paste is too long. Split it into smaller chunks.',
        ];
    }
}
