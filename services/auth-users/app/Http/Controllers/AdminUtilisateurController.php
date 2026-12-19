<?php

namespace App\Http\Controllers;

use App\Events\FournisseurReactive;
use App\Events\FournisseurSuspendu;
use App\Http\Requests\CreerResponsableRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gestion des comptes par un administrateur : création des responsables,
 * suspension/réactivation globale. La suspension d'un fournisseur déclenche
 * l'événement RabbitMQ attendu par catalogue.
 */
class AdminUtilisateurController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'role' => ['nullable', 'in:admin,responsable,marchand,fournisseur,client,livreur'],
            'statut' => ['nullable', 'in:actif,suspendu'],
            'marche_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $utilisateurs = Utilisateur::query()
            ->when($filtres['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filtres['statut'] ?? null, fn ($q, $statut) => $q->where('statut', $statut))
            ->when($filtres['marche_id'] ?? null, fn ($q, $marche) => $q->where('marche_id', $marche))
            ->orderBy('id')
            ->get();

        return response()->json([
            'utilisateurs' => UtilisateurResource::collection($utilisateurs)->resolve($request),
        ]);
    }

    public function creerResponsable(CreerResponsableRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $responsable = Utilisateur::create([
            'nom' => $donnees['nom'],
            'prenom' => $donnees['prenom'] ?? null,
            'date_naissance' => $donnees['date_naissance'] ?? null,
            'sexe' => $donnees['sexe'] ?? null,
            'cin' => $donnees['cin'] ?? null,
            'telephone' => $donnees['telephone'],
            'email' => $donnees['email'] ?? null,
            'adresse' => $donnees['adresse'] ?? null,
            'ville' => $donnees['ville'] ?? null,
            'mot_de_passe' => $donnees['mot_de_passe'],
            'role' => 'responsable',
            'marche_id' => $donnees['marche_id'],
            'statut' => 'actif',
        ]);

        return response()->json([
            'utilisateur' => new UtilisateurResource($responsable),
        ], 201);
    }

    public function suspendre(Request $request, Utilisateur $utilisateur): JsonResponse
    {
        if ((string) $utilisateur->id === UtilisateurConnecte::id($request)) {
            return response()->json([
                'erreur' => 'Un administrateur ne peut pas se suspendre lui-même.',
                'code' => 'auto_suspension_impossible',
            ], 422);
        }

        if ($utilisateur->statut === 'suspendu') {
            return response()->json([
                'utilisateur' => new UtilisateurResource($utilisateur->load('fournisseur')),
                'deja_suspendu' => true,
            ]);
        }

        $utilisateur->update(['statut' => 'suspendu']);

        $fournisseur = $utilisateur->fournisseur;

        if ($fournisseur) {
            event(new FournisseurSuspendu(
                (string) $fournisseur->id,
                (string) $utilisateur->id,
                null,
                'suspension_globale',
            ));
        }

        return response()->json([
            'utilisateur' => new UtilisateurResource($utilisateur->fresh('fournisseur')),
            'evenement_publie' => $fournisseur !== null,
        ]);
    }

    public function reactiver(Utilisateur $utilisateur, Request $request): JsonResponse
    {
        if ($utilisateur->statut === 'actif') {
            return response()->json([
                'utilisateur' => new UtilisateurResource($utilisateur->load('fournisseur')),
                'deja_actif' => true,
            ]);
        }

        $utilisateur->update(['statut' => 'actif']);

        $fournisseur = $utilisateur->fournisseur;

        if ($fournisseur) {
            event(new FournisseurReactive(
                (string) $fournisseur->id,
                (string) $utilisateur->id,
            ));
        }

        return response()->json([
            'utilisateur' => new UtilisateurResource($utilisateur->fresh('fournisseur')),
            'evenement_publie' => $fournisseur !== null,
        ]);
    }
}
