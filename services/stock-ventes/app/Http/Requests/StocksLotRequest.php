<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lecture groupée de stocks (appel interne de commandes : prix et quantités
 * relus à chaque affichage du panier, jamais stockés côté commandes).
 */
class StocksLotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stock_ids' => ['required', 'array', 'min:1', 'max:100'],
            'stock_ids.*' => ['required', 'integer', 'min:1'],
        ];
    }
}
