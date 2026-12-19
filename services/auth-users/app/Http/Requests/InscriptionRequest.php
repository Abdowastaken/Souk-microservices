<?php

namespace App\Http\Requests;

use App\Models\Utilisateur;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Inscription libre d'un marchand, d'un fournisseur, d'un client ou d'un livreur.
 * Les comptes admin et responsable ne sont créés que par un admin.
 *
 * - client : informations personnelles obligatoires (exploitées par l'analyse
 *   de données) et profil `client` ; compte actif immédiatement.
 * - livreur : rattaché à un marché, profil `livreur` en attente de validation
 *   par un admin ou par le responsable de ce marché.
 */
class InscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required_if:role,client', 'nullable', 'string', 'max:100'],
            'date_naissance' => ['required_if:role,client', 'nullable', 'date', 'before:today'],
            'sexe' => ['required_if:role,client', 'nullable', 'in:homme,femme'],
            'cin' => ['required_if:role,client', 'nullable', 'string', 'max:20'],
            'telephone' => ['required', 'string', 'max:20', 'unique:utilisateurs,telephone'],
            'email' => ['nullable', 'email', 'max:150', 'unique:utilisateurs,email'],
            'adresse' => ['required_if:role,client', 'nullable', 'string', 'max:255'],
            'ville' => ['required_if:role,client', 'nullable', 'string', 'max:100'],
            'mot_de_passe' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'in:marchand,fournisseur,client,livreur'],

            // Marchands et livreurs sont rattachés à un marché (contrainte ck_marche_requis).
            'marche_id' => ['required_if:role,marchand,livreur', 'nullable', 'integer', 'min:1'],

            'fournisseur' => ['required_if:role,fournisseur', 'nullable', 'array'],
            'fournisseur.type' => ['required_if:role,fournisseur', 'in:ferme,cultivateur,cooperative,autre'],
            'fournisseur.ville' => ['required_if:role,fournisseur', 'string', 'max:100'],
            'fournisseur.adresse' => ['nullable', 'string', 'max:255'],
            'fournisseur.superficie_ha' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'fournisseur.cultures_principales' => ['nullable', 'string', 'max:255'],

            'client' => ['required_if:role,client', 'nullable', 'array'],
            'client.quartier' => ['required_if:role,client', 'string', 'max:100'],
            'client.profession' => ['nullable', 'string', 'max:100'],
            'client.taille_foyer' => ['nullable', 'integer', 'min:1', 'max:30'],
            'client.mode_reception_prefere' => ['required_if:role,client', 'in:livraison,retrait'],
            'client.canal_decouverte' => ['required_if:role,client', 'in:bouche_a_oreille,reseaux_sociaux,publicite,autre'],
            // accepted_if et non accepted : "accepted" s'appliquerait aussi aux autres rôles.
            'client.consentement_donnees' => ['required_if:role,client', 'accepted_if:role,client'],

            'livreur' => ['required_if:role,livreur', 'nullable', 'array'],
            'livreur.type_vehicule' => ['required_if:role,livreur', 'in:velo,moto'],
            'livreur.zone_livraison' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $cin = $this->input('cin');

                if (is_string($cin) && trim($cin) !== '' && Utilisateur::hacherCin($cin) !== null) {
                    $existe = Utilisateur::where('cin_hash', Utilisateur::hacherCin($cin))->exists();

                    if ($existe) {
                        $validator->errors()->add('cin', 'Ce CIN est déjà utilisé par un autre compte.');
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'nom.required' => 'Le nom est obligatoire.',
            'prenom.required_if' => 'Le prénom est obligatoire pour un client.',
            'date_naissance.required_if' => 'La date de naissance est obligatoire pour un client.',
            'sexe.required_if' => 'Le sexe est obligatoire pour un client.',
            'cin.required_if' => 'Le CIN est obligatoire pour un client.',
            'adresse.required_if' => 'L\'adresse est obligatoire pour un client.',
            'ville.required_if' => 'La ville est obligatoire pour un client.',
            'telephone.required' => 'Le téléphone est obligatoire.',
            'telephone.unique' => 'Ce téléphone est déjà utilisé.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'mot_de_passe.required' => 'Le mot de passe est obligatoire.',
            'mot_de_passe.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'mot_de_passe.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
            'role.in' => 'Le rôle doit être marchand, fournisseur, client ou livreur.',
            'marche_id.required_if' => 'Un marchand ou un livreur doit être rattaché à un marché.',
            'fournisseur.required_if' => 'Le profil fournisseur est obligatoire.',
            'fournisseur.type.required_if' => 'Le type de fournisseur est obligatoire.',
            'fournisseur.ville.required_if' => 'La ville du fournisseur est obligatoire.',
            'client.required_if' => 'Le profil client est obligatoire.',
            'client.quartier.required_if' => 'Le quartier est obligatoire.',
            'client.mode_reception_prefere.required_if' => 'Le mode de réception préféré est obligatoire.',
            'client.mode_reception_prefere.in' => 'Le mode de réception doit être livraison ou retrait.',
            'client.canal_decouverte.required_if' => 'Le canal de découverte est obligatoire.',
            'client.consentement_donnees.required_if' => 'Le consentement au traitement des données est obligatoire.',
            'client.consentement_donnees.accepted_if' => 'Le consentement au traitement des données doit être accepté.',
            'livreur.required_if' => 'Le profil livreur est obligatoire.',
            'livreur.type_vehicule.required_if' => 'Le type de véhicule est obligatoire.',
            'livreur.type_vehicule.in' => 'Le véhicule doit être un vélo ou une moto.',
        ];
    }
}
