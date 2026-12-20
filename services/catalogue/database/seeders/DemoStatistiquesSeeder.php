<?php

namespace Database\Seeders;

use App\Models\Offre;
use App\Models\Produit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Historique de démonstration (environnement local / démo uniquement) :
 * offres publiées sur les 6 derniers mois par les deux fournisseurs validés
 * d'auth-users (DEMO_FOURNISSEUR_IDS). Les plus anciennes sont retirées ou
 * épuisées, les récentes actives.
 *
 * Idempotent : chaque offre est identifiée par (fournisseur, produit, qualité,
 * date de publication), calculée depuis le mois courant. Relancé le même mois,
 * le seeder ne crée rien ; relancé un mois plus tard, il ajoute le nouveau mois.
 */
class DemoStatistiquesSeeder extends Seeder
{
    /**
     * [décalage en mois, index fournisseur, produit, qualité, prix_kg, quantité, jour, statut]
     */
    private const OFFRES = [
        [5, 0, 'Tomate', 'deuxieme', 6.20, 300.000, 3, 'retiree'],
        [5, 1, 'Orange', 'premiere', 5.90, 900.000, 8, 'epuisee'],
        [4, 0, 'Pomme de terre', 'premiere', 3.80, 700.000, 5, 'retiree'],
        [4, 1, 'Banane', 'extra', 10.50, 400.000, 12, 'epuisee'],
        [3, 0, 'Carotte', 'premiere', 5.10, 350.000, 2, 'epuisee'],
        [3, 1, 'Pomme', 'extra', 12.80, 500.000, 15, 'retiree'],
        [3, 1, 'Orange', 'deuxieme', 5.20, 600.000, 20, 'epuisee'],
        [2, 0, 'Tomate', 'extra', 8.90, 450.000, 6, 'masquee'],
        [2, 1, 'Banane', 'deuxieme', 8.10, 300.000, 9, 'retiree'],
        [1, 0, 'Pomme de terre', 'deuxieme', 3.50, 800.000, 4, 'active'],
        [1, 1, 'Pomme', 'deuxieme', 9.70, 650.000, 11, 'active'],
        [0, 0, 'Carotte', 'extra', 6.40, 250.000, 1, 'active'],
        [0, 1, 'Orange', 'premiere', 7.30, 1100.000, 1, 'active'],
    ];

    public function run(): void
    {
        $fournisseurs = (array) config('souk.demo_fournisseur_ids');
        $produits = Produit::query()->pluck('id', 'nom');
        $moisCourant = CarbonImmutable::now()->startOfMonth();

        foreach (self::OFFRES as [$decalage, $indexFournisseur, $nomProduit, $qualite, $prix, $quantite, $jour, $statut]) {
            $fournisseurId = $fournisseurs[$indexFournisseur] ?? null;
            $produitId = $produits[$nomProduit] ?? null;

            if ($fournisseurId === null || $produitId === null) {
                continue;
            }

            $publication = $moisCourant->subMonthsNoOverflow($decalage)->addDays($jour - 1)->setTime(9, 0);

            // Jamais dans le futur : ramenée au 1er du mois courant, valeur stable
            // tout le mois (idempotence).
            if ($publication->isFuture()) {
                $publication = $moisCourant;
            }

            Offre::firstOrCreate(
                [
                    'fournisseur_id' => $fournisseurId,
                    'produit_id' => $produitId,
                    'qualite' => $qualite,
                    'date_publication' => $publication->toDateTimeString(),
                ],
                [
                    'quantite_disponible_kg' => $statut === 'epuisee' ? 0 : $quantite,
                    'quantite_min_kg' => 20.000,
                    'prix_kg' => $prix,
                    'date_disponibilite' => $publication->addDays(3)->toDateString(),
                    'statut' => $statut,
                ],
            );
        }
    }
}
