<?php

namespace App\Http\Controllers;

use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;

/**
 * Routes /interne/* (serveur à serveur, SERVICE_TOKEN) sur les comptes client
 * et marchand. Les réponses sont volontairement minimales :
 *
 *  - clients/{id} : commandes copie nom et prénom dans la commande et préremplit
 *    le contact. Jamais le CIN, l'email ni l'adresse complète.
 *  - marchands/{id} : stock-ventes rattache les stocks existants au marché
 *    du marchand (commande stocks:rattacher-marches) et affiche son nom aux
 *    clients (prénom et nom uniquement, jamais le CIN ni l'email) ;
 *  - livreurs/{id} : livraison vérifie la validation du livreur avant chaque
 *    action et lit son marché ; prénom, nom et téléphone sont montrés au
 *    marchand après acceptation d'une course. Jamais le CIN ni l'email.
 */
class InterneUtilisateurController extends Controller
{
    public function client(string $id): JsonResponse
    {
        $utilisateur = Utilisateur::query()->where('role', 'client')->find($id);

        if (! $utilisateur) {
            return response()->json([
                'erreur' => 'Client introuvable.',
                'code' => 'client_introuvable',
            ], 404);
        }

        return response()->json([
            'client' => [
                'id' => (string) $utilisateur->id,
                'prenom' => $utilisateur->prenom,
                'nom' => $utilisateur->nom,
                'telephone' => $utilisateur->telephone,
                'ville' => $utilisateur->ville,
                'statut' => $utilisateur->statut,
            ],
        ]);
    }

    public function marchand(string $id): JsonResponse
    {
        $utilisateur = Utilisateur::query()->where('role', 'marchand')->find($id);

        if (! $utilisateur) {
            return response()->json([
                'erreur' => 'Marchand introuvable.',
                'code' => 'marchand_introuvable',
            ], 404);
        }

        return response()->json([
            'marchand' => [
                'id' => (string) $utilisateur->id,
                'prenom' => $utilisateur->prenom,
                'nom' => $utilisateur->nom,
                'marche_id' => $utilisateur->marche_id !== null ? (string) $utilisateur->marche_id : null,
                'statut' => $utilisateur->statut,
            ],
        ]);
    }

    public function livreur(string $id): JsonResponse
    {
        $utilisateur = Utilisateur::query()->with('livreur')->where('role', 'livreur')->find($id);

        if (! $utilisateur || $utilisateur->livreur === null) {
            return response()->json([
                'erreur' => 'Livreur introuvable.',
                'code' => 'livreur_introuvable',
            ], 404);
        }

        return response()->json([
            'livreur' => [
                'id' => (string) $utilisateur->id,
                'prenom' => $utilisateur->prenom,
                'nom' => $utilisateur->nom,
                'telephone' => $utilisateur->telephone,
                'marche_id' => $utilisateur->marche_id !== null ? (string) $utilisateur->marche_id : null,
                'statut' => $utilisateur->statut,
                'statut_validation' => $utilisateur->livreur->statut_validation,
                'type_vehicule' => $utilisateur->livreur->type_vehicule,
            ],
        ]);
    }
}
