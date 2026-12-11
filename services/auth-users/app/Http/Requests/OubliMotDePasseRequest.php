<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OubliMotDePasseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'telephone' => ['required', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'telephone.required' => 'Le téléphone est obligatoire.',
        ];
    }
}
