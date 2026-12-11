<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Référentiel produits, géré par un admin ou un responsable de marché.
 */
class ProduitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creation = $this->isMethod('post');
        $id = $this->route('produit')?->id;

        return [
            'nom' => [$creation ? 'required' : 'sometimes', 'string', 'max:100', 'unique:produits,nom'.($id ? ','.$id : '')],
            'categorie' => [$creation ? 'required' : 'sometimes', 'in:legume,fruit,autre'],
            'actif' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nom.required' => 'Le nom du produit est obligatoire.',
            'nom.unique' => 'Ce produit existe déjà.',
            'categorie.required' => 'La catégorie est obligatoire.',
        ];
    }
}
