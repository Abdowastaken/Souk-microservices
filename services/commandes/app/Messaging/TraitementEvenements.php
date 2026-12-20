<?php

namespace App\Messaging;

use App\Exceptions\ConflitMetier;
use App\Models\CommandeClient;
use App\Services\ServiceCommandesClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Traitement idempotent des événements du microservice livraison (contrat :
 * services/livraison, événements LivraisonLivree et LivraisonEchouee,
 * payload { livraison_id, commande_id, livreur_id, date_reelle | motif }).
 * commande_id est l'id de commandes_client.
 *
 *  - livraison.livree  : commande livree et payée, puis commande.client.terminee ;
 *  - livraison.echouee : commande annulee, motif de l'échec,
 *    decision_stock = en_attente ; le stock n'est PAS remis en vente.
 *
 * Tout autre type est acquitté sans effet. Une commande inconnue, ou dont le
 * statut ne permet plus la transition (déjà livrée, annulée par le marchand),
 * est ignorée : un message tardif ou rejoué ne fait jamais reculer une
 * commande. L'insertion dans evenements_traites et la transition partagent
 * la même transaction (repris de b70cf22).
 */
class TraitementEvenements
{
    private const TYPES_SUPPORTES = ['livraison.livree', 'livraison.echouee'];

    public function __construct(private readonly ServiceCommandesClient $service) {}

    /**
     * @param  array<string, mixed>  $enveloppe
     * @return 'traite'|'deja_traite'|'ignore'
     */
    public function traiter(array $enveloppe): string
    {
        $evenementId = $enveloppe['evenement_id'] ?? null;
        $type = $enveloppe['type'] ?? null;

        if (! is_string($evenementId) || trim($evenementId) === '') {
            throw new InvalidArgumentException('Enveloppe invalide : evenement_id manquant.');
        }

        if (! is_string($type) || ! in_array($type, self::TYPES_SUPPORTES, true)) {
            return 'ignore';
        }

        $payload = $enveloppe['payload'] ?? [];

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Enveloppe invalide : payload attendu sous forme d’objet.');
        }

        $commandeId = $payload['commande_id'] ?? null;

        if (! is_scalar($commandeId) || preg_match('/^\d+$/', (string) $commandeId) !== 1) {
            throw new InvalidArgumentException('Événement invalide : commande_id manquant ou incorrect.');
        }

        return DB::transaction(function () use ($evenementId, $type, $payload, $commandeId) {
            $insere = DB::table('evenements_traites')->insertOrIgnore(['evenement_id' => $evenementId]);

            if ($insere === 0) {
                return 'deja_traite';
            }

            $commande = CommandeClient::query()->find((string) $commandeId);

            if ($commande === null) {
                return 'ignore';
            }

            try {
                match ($type) {
                    'livraison.livree' => $this->service->livree($commande),
                    'livraison.echouee' => $this->service->echecLivraison(
                        $commande,
                        is_string($payload['motif'] ?? null) ? mb_substr(trim($payload['motif']), 0, 255) : null,
                    ),
                };
            } catch (ConflitMetier $exception) {
                if ($exception->codeErreur !== 'transition_invalide') {
                    throw $exception;
                }

                Log::warning('Événement de livraison ignoré : transition impossible.', [
                    'type' => $type,
                    'commande_client_id' => (string) $commandeId,
                    'statut' => $commande->statut,
                ]);

                return 'ignore';
            }

            return 'traite';
        });
    }
}
