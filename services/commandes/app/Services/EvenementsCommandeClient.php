<?php

namespace App\Services;

use App\Events\CommandeClientEvenement;
use App\Models\CommandeClient;

/**
 * Construit et publie les événements d'une commande client.
 *
 * Publication SYNCHRONE, appelée dans la transaction de la transition : si
 * RabbitMQ est injoignable, l'exception annule la transition (le marchand
 * réessaie). Un message publié dont la transaction échouerait ensuite est
 * sans danger : livraison ignore une commande déjà suivie et stock-ventes
 * ne crée qu'une vente par commande (ventes.commande_client_id UNIQUE).
 */
class EvenementsCommandeClient
{
    /**
     * Contrat exigé par services/livraison/app/Messaging/TraitementEvenements
     * (branche feat/sprint2-livraison) : commande_id, client_id, marchand_id,
     * adresse, ville, telephone_client obligatoires ; client_nom,
     * client_prenom, marche_id, date_souhaitee, montant_total, lignes facultatifs.
     */
    public function preteALivrer(CommandeClient $commande): void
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
