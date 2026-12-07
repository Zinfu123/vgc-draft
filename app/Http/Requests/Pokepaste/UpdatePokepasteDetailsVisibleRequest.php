<?php

namespace App\Http\Requests\Pokepaste;

use App\Http\Requests\Concerns\ResolvesRoutePokepaste;
use App\Modules\Pokepaste\Services\AuthorizePokepasteEditor;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePokepasteDetailsVisibleRequest extends FormRequest
{
    use ResolvesRoutePokepaste;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'details_visible' => $this->boolean('details_visible'),
        ]);
    }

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
            'details_visible' => ['required', 'boolean'],
        ];
    }
}
