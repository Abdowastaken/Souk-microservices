<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtres du catalogue public (GET /api/catalogue/public/produits).
 */
class CataloguePublicRequest extends FormRequest
{
    public const PAR_PAGE_DEFAUT = 20;

    public const PAR_PAGE_MAX = 50;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'categorie' => ['nullable', 'in:legume,fruit,autre'],
            'q' => ['nullable', 'string', 'max:100'],
            'tri' => ['nullable', 'in:nom,prix'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::PAR_PAGE_MAX],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'categorie.in' => 'La catégorie doit être legume, fruit ou autre.',
            'tri.in' => 'Le tri doit être nom ou prix.',
            'per_page.max' => 'Au plus '.self::PAR_PAGE_MAX.' produits par page.',
        ];
    }
}
