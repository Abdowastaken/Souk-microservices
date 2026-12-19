<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\ConflitMetier;
use App\Models\Commande;
use App\Services\ClientAuthUsers;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\Request;

/**
 * Autorisations liées à une commande.
 *
 * - marchand : sa propre commande ;
 * - client : ses propres commandes (client_id) ;
 * - fournisseur : les commandes de son profil fournisseur (résolu via
 *   auth-users, jamais par une jointure inter-bases) ;
 * - responsable : les commandes de son marché (claim JWT) ;
 * - admin : lecture globale.
 */
trait AccesCommande
{
    protected function fournisseurDuJeton(Request $request): string
    {
        $enCache = $request->attributes->get('fournisseur_id');

        if (is_string($enCache) && $enCache !== '') {
            return $enCache;
        }

        $profil = app(ClientAuthUsers::class)->fournisseurDeUtilisateur(UtilisateurConnecte::id($request));

        if ($profil === null) {
            throw new ConflitMetier(
                'Aucun profil fournisseur n’est associé à ce compte.',
                'profil_fournisseur_absent',
                403,
            );
        }

        if (($profil['statut_validation'] ?? null) !== 'valide') {
            throw new ConflitMetier(
                'Ce compte fournisseur n’est pas validé.',
                'fournisseur_non_valide',
                403,
            );
        }

        $fournisseurId = (string) $profil['id'];
        $request->attributes->set('fournisseur_id', $fournisseurId);

        return $fournisseurId;
    }

    protected function exigerMarchand(Request $request, Commande $commande): void
    {
        if (UtilisateurConnecte::role($request) !== 'marchand') {
            throw new ConflitMetier('Action réservée au marchand.', 'role_insuffisant', 403);
        }

        if (UtilisateurConnecte::id($request) !== (string) $commande->marchand_id) {
            throw new ConflitMetier('Cette commande appartient à un autre marchand.', 'acces_refuse', 403);
        }
    }

    protected function exigerClient(Request $request, Commande $commande): void
    {
        if (UtilisateurConnecte::role($request) !== 'client') {
            throw new ConflitMetier('Action réservée au client.', 'role_insuffisant', 403);
        }

        if ($commande->client_id === null || UtilisateurConnecte::id($request) !== (string) $commande->client_id) {
            throw new ConflitMetier('Cette commande appartient à un autre client.', 'acces_refuse', 403);
        }
    }

    protected function exigerFournisseur(Request $request, Commande $commande): void
    {
        if (UtilisateurConnecte::role($request) !== 'fournisseur') {
            throw new ConflitMetier('Action réservée au fournisseur.', 'role_insuffisant', 403);
        }

        if ($this->fournisseurDuJeton($request) !== (string) $commande->fournisseur_id) {
            throw new ConflitMetier('Cette commande concerne un autre fournisseur.', 'acces_refuse', 403);
        }
    }

    protected function exigerResponsableDuMarche(Request $request, string $marcheId): void
    {
        if (UtilisateurConnecte::estAdmin($request)) {
            return;
        }

        if (UtilisateurConnecte::role($request) !== 'responsable') {
            throw new ConflitMetier('Action réservée au responsable du marché.', 'role_insuffisant', 403);
        }

        if (UtilisateurConnecte::marcheId($request) !== $marcheId) {
            throw new ConflitMetier('Ce dossier concerne un autre marché.', 'acces_refuse', 403);
        }
    }

    protected function exigerLecture(Request $request, Commande $commande): void
    {
        $role = UtilisateurConnecte::role($request);

        if ($role === 'admin') {
            return;
        }

        if ($role === 'marchand' && UtilisateurConnecte::id($request) === (string) $commande->marchand_id) {
            return;
        }

        if ($role === 'client' && $commande->client_id !== null && UtilisateurConnecte::id($request) === (string) $commande->client_id) {
            return;
        }

        if ($role === 'responsable' && $commande->marche_id !== null && UtilisateurConnecte::marcheId($request) === (string) $commande->marche_id) {
            return;
        }

        if ($role === 'fournisseur' && $this->fournisseurDuJeton($request) === (string) $commande->fournisseur_id) {
            return;
        }

        throw new ConflitMetier('Vous n’avez pas accès à cette commande.', 'acces_refuse', 403);
    }
}
