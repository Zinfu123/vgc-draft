<?php

namespace App\Http\Requests\Pokepaste;

use App\Http\Requests\Concerns\ResolvesRoutePokepaste;
use App\Modules\Pokepaste\Services\AuthorizePokepasteEditor;
use Illuminate\Foundation\Http\FormRequest;

class ParseShowdownPasteRequest extends FormRequest
{
    use ResolvesRoutePokepaste;

    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        return app(AuthorizePokepasteEditor::class)->userMayEdit($this->routePokepaste(), $this->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'paste' => ['required', 'string', 'max:65535'],
        ];
    }
}
