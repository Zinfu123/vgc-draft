<?php

namespace App\Http\Requests\PoolTemplate;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Upload a nationaldex_id,cost CSV as a site-wide pool template (site admins only).
 */
class ImportPoolTemplateCsvRequest extends FormRequest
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
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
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
            'csv_file.mimes' => 'Upload a .csv file with nationaldex_id and cost columns.',
            'slug.alpha_dash' => 'The slug may only contain letters, numbers, dashes and underscores.',
        ];
    }
}
