<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\Offre;

/**
 * Règles d'accès aux offres côté fournisseur.
 *
 * Le lien compte utilisateur → profil fournisseur est demandé à auth-users :
 * catalogue n'accède jamais à utilisateurs_db.
 */
class ServiceOffres
{
    public function __construct(private readonly ClientAuthUsers $client) {}

    /**
     * @return array<string, mixed>
     */
    public function fournisseurDuCompte(string $utilisateurId): array
    {
        $fournisseur = $this->client->fournisseurDeUtilisateur($utilisateurId);

        if (! $fournisseur) {
            throw new ConflitMetier(
                'Aucun profil fournisseur n’est associé à ce compte.',
                'profil_fournisseur_absent',
                403,
            );
        }

        return $fournisseur;
    }

    /**
     * @param  array<string, mixed>  $fournisseur
     */
    public function exigerValidation(array $fournisseur): void
    {
        if (($fournisseur['statut_validation'] ?? null) !== 'valide') {
            throw new ConflitMetier(
                'Votre dossier fournisseur n’est pas validé : publication impossible.',
                'fournisseur_non_valide',
                403,
            );
        }
    }

    public function offreDuFournisseur(string $offreId, string $fournisseurId): Offre
    {
        $offre = Offre::find($offreId);

        if (! $offre) {
            throw new ConflitMetier('Offre introuvable.', 'offre_introuvable', 404);
        }

        if ((string) $offre->fournisseur_id !== $fournisseurId) {
            throw new ConflitMetier('Cette offre ne vous appartient pas.', 'offre_non_autorisee', 403);
        }

        return $offre;
    }
}
