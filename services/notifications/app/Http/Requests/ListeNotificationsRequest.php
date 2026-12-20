<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListeNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.(int) config('souk.par_page_max')],
            'non_lues' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'per_page.max' => 'Au plus :max notifications par page.',
            'non_lues.boolean' => 'Le filtre non_lues vaut 0 ou 1.',
        ];
    }
}
