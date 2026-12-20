<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * « Je suis disponible » : position obligatoire pour devenir disponible.
 */
class DisponibiliteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'disponible' => ['required', 'boolean'],
            'latitude' => ['required_if:disponible,true,1', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:disponible,true,1', 'nullable', 'numeric', 'between:-180,180'],
            'precision_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return [
            'disponible.required' => 'Indiquez si vous êtes disponible.',
            'disponible.boolean' => 'La disponibilité doit être vraie ou fausse.',
            'latitude.required_if' => 'Votre position est nécessaire pour être disponible.',
            'longitude.required_if' => 'Votre position est nécessaire pour être disponible.',
            'latitude.between' => 'La latitude doit être comprise entre -90 et 90.',
            'longitude.between' => 'La longitude doit être comprise entre -180 et 180.',
        ];
    }
}
