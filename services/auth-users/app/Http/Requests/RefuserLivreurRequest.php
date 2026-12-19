<?php

namespace App\Http\Requests;

use App\Http\Controllers\LivreurValidationController;
use App\Models\Livreur;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Refus d'un livreur. Le périmètre (admin ou responsable du marché du livreur)
 * est vérifié avant le motif : un livreur hors périmètre répond toujours 403.
 */
class RefuserLivreurRequest extends FormRequest
{
    public function authorize(): bool
    {
        $livreur = $this->route('livreur');

        return $livreur instanceof Livreur
            && LivreurValidationController::estDansPerimetre($this, $livreur);
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(LivreurValidationController::refusHorsPerimetre());
    }

    public function rules(): array
    {
        return [
            'motif_refus' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'motif_refus.required' => 'Le motif de refus est obligatoire.',
        ];
    }
}
