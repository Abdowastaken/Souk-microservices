<?php

namespace App\Services;

use App\Events\CommandeClientEvenement;
use App\Models\CommandeClient;

/**
 * Construit et publie les événements d'une commande client.
 *
 * Appelée dans la transaction de la transition. L'événement est écrit dans
 * l'outbox (listener EnregistreDansOutbox) : il n'existe que si la transition
 * est validée, et le relais outbox:relayer le publie sur RabbitMQ même si le
 * broker était indisponible au moment du clic. Les consommateurs dédupliquent
 * par evenement_id (livraison ignore aussi une commande déjà suivie,
 * stock-ventes ne crée qu'une vente par commande).
 */
class EvenementsCommandeClient
{
    /**
     * Contrat exigé par services/livraison/app/Messaging/TraitementEvenements :
     * commande_id, client_id, marchand_id, adresse, ville, telephone_client
     * obligatoires ; client_nom, client_prenom, marche_id, date_souhaitee,
     * montant_total, lignes facultatifs. Dispatch (facultatifs pour livraison,
     * toujours fournis ici) : destination_latitude / destination_longitude,
     * frais_livraison, note, marche_nom, marche_ville, marche_latitude,
     * marche_longitude (lus sur la fiche interne du marché).
     *
     * @param  array<string, mixed>  $marche
     */
    public function preteALivrer(CommandeClient $commande, array $marche = []): void
    {
        $this->publier('commande.prete_a_livrer', [
            'commande_id' => (string) $commande->id,
            'client_id' => (string) $commande->client_id,
            'client_nom' => $commande->client_nom,
            'client_prenom' => $commande->client_prenom,
            'marchand_id' => (string) $commande->marchand_id,
            'marche_id' => $commande->marche_id !== null ? (string) $commande->marche_id : null,
            'mode_livraison' => 'livraison',
            'adresse' => (string) $commande->adresse_livraison,
            'ville' => (string) $commande->ville,
            'telephone_client' => (string) $commande->telephone_contact,
            'date_souhaitee' => $commande->date_souhaitee?->format('Y-m-d'),
            'montant_total' => (string) $commande->montant_total,
            'lignes' => $this->lignes($commande),
            'note' => $commande->note,
            'frais_livraison' => (string) $commande->frais_livraison,
            'destination_latitude' => $commande->destination_latitude === null ? null : (float) $commande->destination_latitude,
            'destination_longitude' => $commande->destination_longitude === null ? null : (float) $commande->destination_longitude,
            'marche_nom' => isset($marche['nom']) ? (string) $marche['nom'] : null,
            'marche_ville' => isset($marche['ville']) ? (string) $marche['ville'] : null,
            'marche_latitude' => isset($marche['latitude']) ? (float) $marche['latitude'] : null,
            'marche_longitude' => isset($marche['longitude']) ? (float) $marche['longitude'] : null,
        ]);
    }

    /**
     * Consommé par stock-ventes : vente confirmée canal en_ligne.
     */
    public function terminee(CommandeClient $commande): void
    {
        $this->publier('commande.client.terminee', [
            'commande_id' => (string) $commande->id,
            'marchand_id' => (string) $commande->marchand_id,
            'marche_id' => $commande->marche_id !== null ? (string) $commande->marche_id : null,
            'mode_reception' => $commande->mode_reception,
            'statut' => $commande->statut,
            'montant_total' => (string) $commande->montant_total,
            'frais_livraison' => (string) $commande->frais_livraison,
            'lignes' => $this->lignes($commande),
        ]);
    }

    public function annulee(CommandeClient $commande, string $statutPrecedent): void
    {
        $this->publier('commande.client.annulee', $this->resume($commande) + [
            'statut_precedent' => $statutPrecedent,
            'motif' => $commande->motif,
        ]);
    }

    public function echouee(CommandeClient $commande): void
    {
        $this->publier('commande.client.echouee', $this->resume($commande) + [
            'motif' => $commande->motif,
            'decision_stock' => $commande->decision_stock,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function publier(string $type, array $payload): void
    {
        event(new CommandeClientEvenement($type, $payload));
    }

    /**
     * @return array<string, mixed>
     */
    private function resume(CommandeClient $commande): array
    {
        return [
            'commande_id' => (string) $commande->id,
            'client_id' => (string) $commande->client_id,
            'marchand_id' => (string) $commande->marchand_id,
            'marche_id' => $commande->marche_id !== null ? (string) $commande->marche_id : null,
            'mode_reception' => $commande->mode_reception,
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function lignes(CommandeClient $commande): array
    {
        return $commande->lignes->map(fn ($ligne) => [
            'stock_id' => (string) $ligne->stock_id,
            'produit_id' => (string) $ligne->produit_id,
            'produit_nom' => (string) $ligne->produit_nom,
            'quantite_kg' => (string) $ligne->quantite_kg,
            'prix_kg' => (string) $ligne->prix_kg,
        ])->values()->all();
    }
}
