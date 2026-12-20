<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation du panier : mode de réception, contact et, pour une livraison,
 * adresse, ville et destination GPS (repère posé sur la carte, dans le cadre
 * du Maroc défini par config/livraison.php).
 */
class ValiderPanierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode_reception' => ['required', 'in:livraison,retrait'],
            'telephone_contact' => ['required', 'string', 'regex:/^[0-9+ ().-]{8,20}$/'],
            'adresse_livraison' => ['required_if:mode_reception,livraison', 'nullable', 'string', 'max:255'],
            'ville' => ['required_if:mode_reception,livraison', 'nullable', 'string', 'max:100'],
            'destination_latitude' => ['required_if:mode_reception,livraison', 'nullable', 'numeric', 'between:-90,90'],
            'destination_longitude' => ['required_if:mode_reception,livraison', 'nullable', 'numeric', 'between:-180,180'],
            'note' => ['nullable', 'string', 'max:500'],
            'date_souhaitee' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /**
     * Destination dans le cadre du Maroc (après les règles de bornes).
     */
    public function after(): array
    {
        return [
            function ($validator) {
                if ($this->input('mode_reception') !== 'livraison' || $validator->errors()->hasAny(['destination_latitude', 'destination_longitude'])) {
                    return;
                }

                $cadre = config('livraison.cadre_maroc');
                $latitude = (float) $this->input('destination_latitude');
                $longitude = (float) $this->input('destination_longitude');

                if ($latitude < $cadre['latitude_min'] || $latitude > $cadre['latitude_max']
                    || $longitude < $cadre['longitude_min'] || $longitude > $cadre['longitude_max']) {
                    $validator->errors()->add('destination_latitude', 'La destination doit se trouver au Maroc.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'mode_reception.required' => 'Choisissez le retrait chez le marchand ou la livraison.',
            'mode_reception.in' => 'Le mode de réception doit être « retrait » ou « livraison ».',
            'telephone_contact.required' => 'Un numéro de téléphone de contact est obligatoire.',
            'telephone_contact.regex' => 'Le numéro de téléphone n’est pas valide.',
            'adresse_livraison.required_if' => 'L’adresse de livraison est obligatoire.',
            'adresse_livraison.max' => 'L’adresse ne doit pas dépasser 255 caractères.',
            'ville.required_if' => 'La ville de livraison est obligatoire.',
            'destination_latitude.required_if' => 'Placez le repère de livraison sur la carte.',
            'destination_longitude.required_if' => 'Placez le repère de livraison sur la carte.',
            'destination_latitude.numeric' => 'La latitude de la destination est invalide.',
            'destination_longitude.numeric' => 'La longitude de la destination est invalide.',
            'destination_latitude.between' => 'La latitude doit être comprise entre -90 et 90.',
            'destination_longitude.between' => 'La longitude doit être comprise entre -180 et 180.',
            'note.max' => 'La note ne doit pas dépasser 500 caractères.',
            'date_souhaitee.date_format' => 'La date souhaitée doit être au format AAAA-MM-JJ.',
            'date_souhaitee.after_or_equal' => 'La date souhaitée ne peut pas être passée.',
        ];
    }
}
