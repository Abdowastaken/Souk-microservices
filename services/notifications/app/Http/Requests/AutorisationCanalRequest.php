<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Corps envoyé par pusher-js / Laravel Echo lors de l'abonnement à un canal
 * privé (application/x-www-form-urlencoded ou JSON).
 */
class AutorisationCanalRequest extends FormRequest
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
            'socket_id' => ['required', 'string', 'max:50', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'socket_id.required' => 'Identifiant de connexion WebSocket manquant.',
            'socket_id.regex' => 'Identifiant de connexion WebSocket invalide.',
            'channel_name.required' => 'Nom du canal manquant.',
        ];
    }
}
