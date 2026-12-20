<?php

namespace Database\Seeders;

use App\Models\Offre;
use App\Models\Produit;
use Illuminate\Database\Seeder;

/**
 * Jeu de démonstration de la phase 2 (catalogue) :
 * 6 fruits/légumes et des offres actives portées par les deux fournisseurs
 * validés du seeder d'auth-users.
 *
 * Les offres utilisent des identifiants fournisseur copiés (BIGINT simple,
 * aucune FK croisée), configurables via DEMO_FOURNISSEUR_IDS.
 *
 * Seeder idempotent : relançable sans doublon.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $produits = collect([
            ['nom' => 'Tomate', 'categorie' => 'legume'],
            ['nom' => 'Pomme de terre', 'categorie' => 'legume'],
            ['nom' => 'Carotte', 'categorie' => 'legume'],
            ['nom' => 'Pomme', 'categorie' => 'fruit'],
            ['nom' => 'Banane', 'categorie' => 'fruit'],
            ['nom' => 'Orange', 'categorie' => 'fruit'],
        ])->mapWithKeys(function (array $produit) {
            $modele = Produit::updateOrCreate(
                ['nom' => $produit['nom']],
                ['categorie' => $produit['categorie'], 'actif' => true],
            );

            return [$modele->nom => $modele];
        });

        $fournisseurs = (array) config('souk.demo_fournisseur_ids');

        $catalogue = [
            ['produit' => 'Tomate', 'fournisseur' => 0, 'quantite' => 850.000, 'min' => 20.000, 'prix' => 7.50, 'qualite' => 'premiere'],
            ['produit' => 'Pomme de terre', 'fournisseur' => 0, 'quantite' => 1200.000, 'min' => 50.000, 'prix' => 4.20, 'qualite' => 'extra'],
            ['produit' => 'Carotte', 'fournisseur' => 0, 'quantite' => 400.000, 'min' => 25.000, 'prix' => 5.80, 'qualite' => 'deuxieme'],
            ['produit' => 'Orange', 'fournisseur' => 1, 'quantite' => 2000.000, 'min' => 100.000, 'prix' => 6.90, 'qualite' => 'extra'],
            ['produit' => 'Banane', 'fournisseur' => 1, 'quantite' => 650.000, 'min' => 30.000, 'prix' => 9.40, 'qualite' => 'premiere'],
            ['produit' => 'Pomme', 'fournisseur' => 1, 'quantite' => 900.000, 'min' => 40.000, 'prix' => 11.20, 'qualite' => 'premiere'],
        ];

        foreach ($catalogue as $ligne) {
            $fournisseurId = $fournisseurs[$ligne['fournisseur']] ?? null;

            if ($fournisseurId === null) {
                continue;
            }

            $produit = $produits[$ligne['produit']];

            Offre::firstOrCreate(
                [
                    'fournisseur_id' => $fournisseurId,
                    'produit_id' => $produit->id,
                    'qualite' => $ligne['qualite'],
                ],
                [
                    'quantite_disponible_kg' => $ligne['quantite'],
                    'quantite_min_kg' => $ligne['min'],
                    'prix_kg' => $ligne['prix'],
                    'date_publication' => now(),
                    'date_disponibilite' => now()->addDays(7)->toDateString(),
                    'statut' => 'active',
                ],
            );
        }

        // Historique de démonstration pour les statistiques : jamais hors local / démo.
        if (app()->environment(['local', 'demo'])) {
            $this->call(DemoStatistiquesSeeder::class);
        }
    }
}
