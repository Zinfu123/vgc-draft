<?php

namespace App\Http\Requests\PoolTemplate;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Publish or hide a pool template in the public catalog (site admins only).
 */
class UpdatePoolTemplatePublishedRequest extends FormRequest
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
            'is_published' => ['required', 'boolean'],
        ];
    }
}
