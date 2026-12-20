<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtres du catalogue public de détail (stocks des marchands).
 */
class StockPublicRequest extends FormRequest
{
    public const PAR_PAGE_DEFAUT = 12;

    public const PAR_PAGE_MAX = 50;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'marche_id' => ['nullable', 'integer', 'min:1'],
            'categorie' => ['nullable', 'in:legume,fruit,autre'],
            'q' => ['nullable', 'string', 'max:100'],
            'tri' => ['nullable', 'in:nom,prix,prix_desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::PAR_PAGE_MAX],
        ];
    }

    public function messages(): array
    {
        return [
            'categorie.in' => 'La catégorie doit être legume, fruit ou autre.',
            'tri.in' => 'Le tri doit être nom, prix ou prix_desc.',
            'per_page.max' => 'Au plus '.self::PAR_PAGE_MAX.' résultats par page.',
        ];
    }
}
