<?php

namespace App\Messaging;

use App\Models\Stock;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Traitement idempotent de commande.receptionnee.
 *
 * L'insertion dans evenements_traites (insertOrIgnore, atomique) et l'écriture
 * du stock partagent la même transaction : un message rejoué est détecté par
 * la clé primaire et acquitté sans rejouer l'entrée en stock.
 */
class TraitementEvenements
{
    private const TYPES_SUPPORTES = ['commande.receptionnee'];

    /**
     * @param  array<string, mixed>  $enveloppe
     * @return 'traite'|'deja_traite'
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

        return DB::transaction(function () use ($evenementId, $type, $payload) {
            $insere = DB::table('evenements_traites')->insertOrIgnore([
                'evenement_id' => $evenementId,
            ]);

            if ($insere === 0) {
                return 'deja_traite';
            }

            match ($type) {
                'commande.receptionnee' => $this->receptionner($payload),
            };

            return 'traite';
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function receptionner(array $payload): void
    {
        $marchandId = $payload['marchand_id'] ?? null;
        $commandeId = $payload['commande_id'] ?? null;
        $lignes = $payload['lignes'] ?? null;

        if ($marchandId === null || (string) $marchandId === '') {
            throw new InvalidArgumentException('Événement invalide : marchand_id manquant.');
        }

        if ($commandeId === null || (string) $commandeId === '') {
            throw new InvalidArgumentException('Événement invalide : commande_id manquant.');
        }

        if (! is_array($lignes)) {
            throw new InvalidArgumentException('Événement invalide : lignes attendues sous forme de tableau.');
        }

        foreach ($lignes as $ligne) {
            if (! is_array($ligne)) {
                throw new InvalidArgumentException('Événement invalide : ligne non exploitable.');
            }

            $produitId = $ligne['produit_id'] ?? null;
            $produitNom = $ligne['produit_nom'] ?? null;
            $quantite = $ligne['quantite_recue_kg'] ?? null;
            $prix = $ligne['prix_kg'] ?? null;

            if ($produitId === null || (string) $produitId === '' || ! is_string($produitNom) || $produitNom === '') {
                throw new InvalidArgumentException('Événement invalide : produit_id/produit_nom manquant.');
            }

            if ($quantite === null || ! is_numeric($quantite)) {
                throw new InvalidArgumentException('Événement invalide : quantite_recue_kg manquante.');
            }

            $quantiteNormalisee = Montant::quantite((string) $quantite);

            if (bccomp($quantiteNormalisee, '0', 3) <= 0) {
                // Rien de reçu sur cette ligne : aucun mouvement à écrire.
                continue;
            }

            if ($prix === null || ! is_numeric($prix)) {
                throw new InvalidArgumentException('Événement invalide : prix_kg manquant.');
            }

            $stock = Stock::query()
                ->where('marchand_id', (string) $marchandId)
                ->where('produit_id', (string) $produitId)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                $stock = Stock::create([
                    'marchand_id' => (string) $marchandId,
                    'produit_id' => (string) $produitId,
                    'produit_nom' => $produitNom,
                    'quantite_kg' => '0.000',
                    'prix_vente_kg' => Montant::arrondir((string) $prix),
                    'seuil_alerte_kg' => '0.000',
                ]);
            }

            $stock->update([
                'produit_nom' => $produitNom,
                'quantite_kg' => bcadd((string) $stock->quantite_kg, $quantiteNormalisee, 3),
            ]);

            $stock->mouvements()->create([
                'type' => 'reception',
                'quantite_kg' => $quantiteNormalisee,
                'reference_type' => 'commande',
                'reference_id' => (string) $commandeId,
                'motif' => 'Réception commande '.$commandeId,
            ]);
        }
    }
}
