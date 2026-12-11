<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Connexion par téléphone OU email, plus mot de passe.
 */
class ConnexionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'telephone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'mot_de_passe' => ['required', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                if (! $this->filled('telephone') && ! $this->filled('email')) {
                    $validator->errors()->add('telephone', 'Indiquez un téléphone ou un email.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'mot_de_passe.required' => 'Le mot de passe est obligatoire.',
        ];
    }
}
