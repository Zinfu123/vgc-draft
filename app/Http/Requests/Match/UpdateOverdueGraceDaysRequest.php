<?php

namespace App\Http\Requests\Match;

use App\Http\Requests\Concerns\ResolvesRouteLeague;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Update the overdue grace period (league admins only).
 */
class UpdateOverdueGraceDaysRequest extends FormRequest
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
            'grace_days' => ['required', 'integer', 'min:0', 'max:14'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'grace_days.max' => 'The grace period can be at most 14 days.',
        ];
    }
}
