<?php

namespace App\Services;

use App\Events\CommandeClientEvenement;
use App\Models\Commande;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Publication des événements d'une commande CLIENT vers le service livraison.
 *
 * - Sans effet pour une commande marchand (client_id NULL).
 * - La commande est déjà enregistrée quand l'événement part : si RabbitMQ est
 *   indisponible, l'échec est journalisé (niveau error) sans faire échouer la
 *   requête du client, dont la commande existe bel et bien.
 */
class EvenementsClient
{
    public function validee(Commande $commande): void
    {
        $this->publier($commande, CommandeClientEvenement::validee($this->payload($commande)));
    }

    public function acceptee(Commande $commande): void
    {
        $this->publier($commande, CommandeClientEvenement::acceptee($this->payload($commande)));
    }

    public function annulee(Commande $commande): void
    {
        $this->publier($commande, CommandeClientEvenement::annulee($this->payload($commande)));
    }

    private function publier(Commande $commande, CommandeClientEvenement $evenement): void
    {
        if ($commande->client_id === null) {
            return;
        }

        try {
            event($evenement);
        } catch (Throwable $exception) {
            Log::error('Publication RabbitMQ impossible pour la commande '.$commande->id, [
                'type' => $evenement->type(),
                'evenement_id' => $evenement->evenementId(),
                'erreur' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Commande $commande): array
    {
        $commande->loadMissing('lignes', 'livraison');

        return [
            'commande_id' => (string) $commande->id,
            'client_id' => $commande->client_id !== null ? (string) $commande->client_id : null,
            'fournisseur_id' => (string) $commande->fournisseur_id,
            'statut' => $commande->statut,
            'mode_livraison' => $commande->mode_livraison,
            'adresse' => $commande->adresse_livraison,
            'telephone_contact' => $commande->telephone_contact,
            'date_souhaitee' => $commande->date_souhaitee?->format('Y-m-d'),
            'montant_total' => (string) $commande->montant_total,
            'lignes' => $commande->lignes->map(fn ($ligne) => [
                'produit_id' => (string) $ligne->produit_id,
                'produit_nom' => (string) $ligne->produit_nom,
                'quantite_kg' => (string) $ligne->quantite_kg,
            ])->values()->all(),
        ];
    }
}
