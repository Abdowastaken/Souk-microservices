<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Création ou affectation d'une boutique (libre / occupee).
 */
class BoutiqueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creation = $this->isMethod('post');

        return [
            'numero' => [$creation ? 'required' : 'sometimes', 'string', 'max:20'],
            'nom_commerce' => ['nullable', 'string', 'max:150'],
            'marchand_id' => ['nullable', 'integer', 'min:1'],
            'loyer_mensuel' => [$creation ? 'required' : 'sometimes', 'numeric', 'min:0', 'max:99999999.99'],
            'statut' => ['sometimes', 'in:libre,occupee'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $statut = $this->input('statut');
                $marchand = $this->input('marchand_id');

                if ($statut === 'occupee' && $marchand === null && $this->isMethod('post')) {
                    $validator->errors()->add(
                        'marchand_id',
                        'Une boutique occupée doit être affectée à un marchand.',
                    );
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'numero.required' => 'Le numéro de boutique est obligatoire.',
            'loyer_mensuel.required' => 'Le loyer mensuel est obligatoire.',
        ];
    }
}
