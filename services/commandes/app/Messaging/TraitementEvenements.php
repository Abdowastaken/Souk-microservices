<?php

namespace App\Messaging;

use App\Models\Commande;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Traitement idempotent de livraison.statut_modifie (SOUK-37).
 *
 * Le service livraison est maître de l'avancement physique de la livraison :
 * commandes reflète ce statut sur les commandes CLIENT uniquement.
 *
 *  - en_cours : commande acceptee / en_preparation  -> en_livraison
 *  - terminee : commande acceptee / en_preparation / en_livraison -> livree
 *
 * Tout autre statut ou statut de commande (annulée, déjà livrée...) est
 * ignoré : un message tardif ou rejoué ne fait jamais reculer une commande.
 * L'insertion dans evenements_traites et la mise à jour partagent la même
 * transaction.
 */
class TraitementEvenements
{
    private const TYPES_SUPPORTES = ['livraison.statut_modifie'];

    /**
     * @param  array<string, mixed>  $enveloppe
     * @return 'traite'|'deja_traite'|'ignore'
     */
    public function traiter(array $enveloppe): string
    {
        $evenementId = $enveloppe['evenement_id'] ?? null;
        $type = $enveloppe['type'] ?? null;

        if (! is_string($evenementId) || $evenementId === '') {
            throw new InvalidArgumentException('Enveloppe invalide : evenement_id manquant.');
        }

        if (! is_string($type) || ! in_array($type, self::TYPES_SUPPORTES, true)) {
            throw new InvalidArgumentException('Type d’événement non pris en charge : '.(string) $type);
        }

        $payload = $enveloppe['payload'] ?? [];

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Enveloppe invalide : payload attendu sous forme d’objet.');
        }

        return DB::transaction(function () use ($evenementId, $payload) {
            $insere = DB::table('evenements_traites')->insertOrIgnore([
                'evenement_id' => $evenementId,
            ]);

            if ($insere === 0) {
                return 'deja_traite';
            }

            return $this->appliquerStatutLivraison($payload);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return 'traite'|'ignore'
     */
    private function appliquerStatutLivraison(array $payload): string
    {
        $commandeId = $payload['commande_id'] ?? null;
        $statut = $payload['statut'] ?? null;

        if ($commandeId === null || (string) $commandeId === '') {
            throw new InvalidArgumentException('Événement invalide : commande_id manquant.');
        }

        if (! is_string($statut) || $statut === '') {
            throw new InvalidArgumentException('Événement invalide : statut manquant.');
        }

        /** @var Commande|null $commande */
        $commande = Commande::query()->lockForUpdate()->find((string) $commandeId);

        if ($commande === null || $commande->client_id === null) {
            return 'ignore';
        }

        $livraison = $commande->livraison;

        if ($statut === 'en_cours' && in_array($commande->statut, ['acceptee', 'en_preparation'], true)) {
            $commande->update(['statut' => 'en_livraison']);
            $livraison?->update(['statut' => 'en_cours']);

            return 'traite';
        }

        if ($statut === 'terminee' && in_array($commande->statut, ['acceptee', 'en_preparation', 'en_livraison'], true)) {
            $dateReelle = $payload['date_reelle'] ?? null;

            $commande->update(['statut' => 'livree']);
            $livraison?->update([
                'statut' => 'terminee',
                'date_reelle' => is_string($dateReelle) && $dateReelle !== '' ? $dateReelle : now()->toDateString(),
            ]);

            return 'traite';
        }

        return 'ignore';
    }
}
