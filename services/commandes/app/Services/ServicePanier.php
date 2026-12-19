<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\Commande;
use App\Models\LignePanier;
use App\Models\Panier;
use App\Support\Metriques;
use App\Support\Montant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Panier d'un client et validation en commandes (SOUK-36).
 *
 * - Le panier ne stocke que (offre, quantité) : prix, nom et disponibilité
 *   sont relus dans catalogue à chaque lecture.
 * - À la validation, le panier est découpé en UNE commande par fournisseur
 *   (règle conservée : une commande = un fournisseur). Tout est créé dans une
 *   seule transaction : soit toutes les commandes existent, soit aucune.
 * - Les prix sont copiés dans lignes_commande au moment de la validation.
 */
class ServicePanier
{
    public function __construct(
        private readonly ClientCatalogue $catalogue,
        private readonly EvenementsClient $evenements,
    ) {}

    /**
     * Panier enrichi par le catalogue.
     *
     * @return array{lignes: array<int, array<string, mixed>>, groupes: array<int, array<string, mixed>>, total: string, nombre_articles: int, problemes: int}
     */
    public function contenu(string $clientId): array
    {
        $panier = Panier::query()->where('client_id', $clientId)->first();

        if ($panier === null) {
            return $this->vide();
        }

        return $this->enrichir($panier->lignes()->get());
    }

    /**
     * Ajoute une offre au panier (cumule la quantité si elle y est déjà).
     */
    public function ajouter(string $clientId, string $offreId, string $quantiteKg): array
    {
        $quantite = Montant::quantite($quantiteKg);

        return DB::transaction(function () use ($clientId, $offreId, $quantite) {
            $panier = Panier::query()->firstOrCreate(['client_id' => $clientId]);

            $ligne = LignePanier::query()
                ->where('panier_id', $panier->id)
                ->where('offre_id', $offreId)
                ->lockForUpdate()
                ->first();

            $nouvelle = $ligne !== null
                ? bcadd((string) $ligne->quantite_kg, $quantite, 3)
                : $quantite;

            $this->verifierOffre($offreId, $nouvelle);

            if ($ligne !== null) {
                $ligne->update(['quantite_kg' => $nouvelle]);
            } else {
                $panier->lignes()->create(['offre_id' => $offreId, 'quantite_kg' => $nouvelle]);
            }

            return $this->enrichir($panier->lignes()->get());
        });
    }

    /**
     * Fixe la quantité d'une ligne du panier.
     */
    public function modifier(string $clientId, string $offreId, string $quantiteKg): array
    {
        $quantite = Montant::quantite($quantiteKg);

        $panier = Panier::query()->where('client_id', $clientId)->first();
        $ligne = $panier?->lignes()->where('offre_id', $offreId)->first();

        if ($ligne === null) {
            throw new ConflitMetier('Cette offre n’est pas dans votre panier.', 'ligne_panier_introuvable', 404);
        }

        $this->verifierOffre($offreId, $quantite);

        $ligne->update(['quantite_kg' => $quantite]);

        return $this->enrichir($panier->lignes()->get());
    }

    public function retirer(string $clientId, string $offreId): array
    {
        $panier = Panier::query()->where('client_id', $clientId)->first();

        if ($panier === null) {
            return $this->vide();
        }

        $panier->lignes()->where('offre_id', $offreId)->delete();

        return $this->enrichir($panier->lignes()->get());
    }

    public function vider(string $clientId): array
    {
        $panier = Panier::query()->where('client_id', $clientId)->first();

        $panier?->lignes()->delete();

        return $this->vide();
    }

    /**
     * Valide le panier : une commande par fournisseur, le panier est vidé.
     *
     * @param  array{mode_livraison: string, adresse?: string|null, telephone_contact?: string|null, date_souhaitee?: string|null}  $donnees
     * @return Collection<int, Commande>
     */
    public function valider(string $clientId, array $donnees): Collection
    {
        $panier = Panier::query()->where('client_id', $clientId)->first();
        $lignesPanier = $panier?->lignes()->get() ?? collect();

        if ($lignesPanier->isEmpty()) {
            throw new ConflitMetier('Votre panier est vide.', 'panier_vide', 422);
        }

        if (($donnees['mode_livraison'] ?? null) === 'livraison' && trim((string) ($donnees['adresse'] ?? '')) === '') {
            throw new ConflitMetier('L’adresse de livraison est obligatoire.', 'adresse_requise', 422);
        }

        $offres = $this->offresParId($lignesPanier);

        /** @var array<string, array<int, array<string, mixed>>> $parFournisseur */
        $parFournisseur = [];

        foreach ($lignesPanier as $ligne) {
            $offre = $this->offreValide($offres, (string) $ligne->offre_id, (string) $ligne->quantite_kg);
            $parFournisseur[(string) $offre['fournisseur_id']][] = [
                'offre' => $offre,
                'quantite' => Montant::quantite((string) $ligne->quantite_kg),
            ];
        }

        $commandes = DB::transaction(function () use ($clientId, $donnees, $parFournisseur, $panier) {
            $creees = collect();

            foreach ($parFournisseur as $fournisseurId => $lignes) {
                $total = '0.00';

                foreach ($lignes as $ligne) {
                    $total = bcadd($total, bcmul($ligne['quantite'], (string) $ligne['offre']['prix_kg'], 2), 2);
                }

                $commande = Commande::create([
                    'marchand_id' => null,
                    'client_id' => $clientId,
                    'fournisseur_id' => $fournisseurId,
                    'marche_id' => null,
                    'mode_livraison' => $donnees['mode_livraison'],
                    'adresse_livraison' => $donnees['mode_livraison'] === 'livraison' ? ($donnees['adresse'] ?? null) : null,
                    'telephone_contact' => $donnees['telephone_contact'] ?? null,
                    'date_souhaitee' => $donnees['date_souhaitee'] ?? null,
                    'statut' => 'en_attente',
                    'statut_paiement' => 'non_paye',
                    'montant_total' => Montant::arrondir($total),
                ]);

                foreach ($lignes as $ligne) {
                    $commande->lignes()->create([
                        'offre_id' => (string) $ligne['offre']['id'],
                        'produit_id' => (string) $ligne['offre']['produit_id'],
                        'produit_nom' => (string) ($ligne['offre']['produit']['nom'] ?? 'Produit '.$ligne['offre']['produit_id']),
                        'quantite_kg' => $ligne['quantite'],
                        'prix_kg' => (string) $ligne['offre']['prix_kg'],
                    ]);
                }

                $commande->livraison()->create([
                    'mode' => $donnees['mode_livraison'],
                    'adresse' => $commande->adresse_livraison,
                    'date_prevue' => $donnees['date_souhaitee'] ?? null,
                    'statut' => 'planifiee',
                ]);

                $creees->push($commande->load(['lignes', 'livraison', 'paiements', 'reclamations']));
            }

            // Le panier est vidé dans la même transaction que la création.
            $panier->lignes()->delete();

            return $creees;
        });

        foreach ($commandes as $commande) {
            Metriques::incrementer('orders_created_total');
            $this->evenements->validee($commande);
        }

        return $commandes;
    }

    /**
     * @return array{lignes: array<int, array<string, mixed>>, groupes: array<int, array<string, mixed>>, total: string, nombre_articles: int, problemes: int}
     */
    private function vide(): array
    {
        return ['lignes' => [], 'groupes' => [], 'total' => '0.00', 'nombre_articles' => 0, 'problemes' => 0];
    }

    /**
     * Vérifie qu'une offre existe, est active et que la quantité respecte
     * le minimum et le stock disponible.
     */
    private function verifierOffre(string $offreId, string $quantite): void
    {
        $offres = $this->catalogue->offresLot([$offreId]);
        $parId = [];

        foreach ($offres as $offre) {
            $parId[(string) $offre['id']] = $offre;
        }

        $this->offreValide($parId, $offreId, $quantite);
    }

    /**
     * @param  array<string, array<string, mixed>>  $offres
     * @return array<string, mixed>
     */
    private function offreValide(array $offres, string $offreId, string $quantite): array
    {
        if (! isset($offres[$offreId])) {
            throw new ConflitMetier('Offre introuvable : '.$offreId.'.', 'offre_introuvable', 422);
        }

        $offre = $offres[$offreId];
        $nom = $offre['produit']['nom'] ?? $offreId;

        if (($offre['statut'] ?? null) !== 'active') {
            throw new ConflitMetier('L’offre « '.$nom.' » n’est plus disponible.', 'offre_indisponible', 422);
        }

        $minimum = Montant::quantite((string) ($offre['quantite_min_kg'] ?? '0'));

        if (bccomp(Montant::quantite($quantite), $minimum, 3) < 0) {
            throw new ConflitMetier(
                'La quantité minimale pour « '.$nom.' » est de '.$minimum.' kg.',
                'quantite_minimum_non_atteinte',
                422,
            );
        }

        if (bccomp(Montant::quantite($quantite), Montant::quantite((string) ($offre['quantite_disponible_kg'] ?? '0')), 3) > 0) {
            throw new ConflitMetier(
                'Quantité demandée supérieure au stock disponible pour « '.$nom.' » ('.$offre['quantite_disponible_kg'].' kg).',
                'stock_insuffisant',
                422,
            );
        }

        return $offre;
    }

    /**
     * @param  Collection<int, LignePanier>  $lignes
     * @return array<string, array<string, mixed>>
     */
    private function offresParId(Collection $lignes): array
    {
        $offres = $this->catalogue->offresLot($lignes->pluck('offre_id')->map(fn ($id) => (string) $id)->all());
        $parId = [];

        foreach ($offres as $offre) {
            $parId[(string) $offre['id']] = $offre;
        }

        return $parId;
    }

    /**
     * Lecture enrichie : prix et noms du catalogue, problèmes signalés ligne
     * par ligne (offre retirée, stock insuffisant, minimum non atteint) sans
     * jamais bloquer l'affichage du panier.
     *
     * @param  Collection<int, LignePanier>  $lignesPanier
     * @return array{lignes: array<int, array<string, mixed>>, groupes: array<int, array<string, mixed>>, total: string, nombre_articles: int, problemes: int}
     */
    private function enrichir(Collection $lignesPanier): array
    {
        if ($lignesPanier->isEmpty()) {
            return $this->vide();
        }

        $offres = $this->offresParId($lignesPanier);
        $lignes = [];
        $groupes = [];
        $total = '0.00';
        $problemes = 0;

        foreach ($lignesPanier as $ligne) {
            $offreId = (string) $ligne->offre_id;
            $offre = $offres[$offreId] ?? null;
            $quantite = Montant::quantite((string) $ligne->quantite_kg);
            $probleme = null;

            if ($offre === null || ($offre['statut'] ?? null) !== 'active') {
                $probleme = 'Cette offre n’est plus disponible.';
            } elseif (bccomp($quantite, Montant::quantite((string) $offre['quantite_disponible_kg']), 3) > 0) {
                $probleme = 'Stock insuffisant (disponible : '.$offre['quantite_disponible_kg'].' kg).';
            } elseif (bccomp($quantite, Montant::quantite((string) ($offre['quantite_min_kg'] ?? '0')), 3) < 0) {
                $probleme = 'Quantité minimale : '.$offre['quantite_min_kg'].' kg.';
            }

            $prix = $offre !== null ? (string) $offre['prix_kg'] : null;
            $sousTotal = $prix !== null ? bcmul($quantite, $prix, 2) : '0.00';

            if ($probleme === null) {
                $total = bcadd($total, $sousTotal, 2);
            } else {
                $problemes++;
            }

            $entree = [
                'offre_id' => $offreId,
                'produit_id' => $offre !== null ? (string) $offre['produit_id'] : null,
                'produit_nom' => $offre['produit']['nom'] ?? null,
                'fournisseur_id' => $offre !== null ? (string) $offre['fournisseur_id'] : null,
                'qualite' => $offre['qualite'] ?? null,
                'quantite_kg' => $quantite,
                'quantite_min_kg' => $offre['quantite_min_kg'] ?? null,
                'quantite_disponible_kg' => $offre['quantite_disponible_kg'] ?? null,
                'prix_kg' => $prix,
                'sous_total' => $sousTotal,
                'valide' => $probleme === null,
                'probleme' => $probleme,
            ];

            $lignes[] = $entree;

            $cle = $entree['fournisseur_id'] ?? 'inconnu';
            $groupes[$cle]['fournisseur_id'] = $entree['fournisseur_id'];
            $groupes[$cle]['sous_total'] = bcadd($groupes[$cle]['sous_total'] ?? '0.00', $probleme === null ? $sousTotal : '0.00', 2);
            $groupes[$cle]['offres'][] = $offreId;
        }

        return [
            'lignes' => $lignes,
            'groupes' => array_values($groupes),
            'total' => $total,
            'nombre_articles' => count($lignes),
            'problemes' => $problemes,
        ];
    }
}
