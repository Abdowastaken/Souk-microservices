<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtres des listes de commandes client (client, marchand, admin, responsable).
 */
class ListeCommandesClientRequest extends FormRequest
{
    public const STATUTS = 'en_attente,acceptee,refusee,en_preparation,prete_a_recuperer,prete_a_livrer,en_livraison,livree,retiree,annulee';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'statut' => ['nullable', 'in:'.self::STATUTS],
            'decision_stock' => ['nullable', 'in:en_attente'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
