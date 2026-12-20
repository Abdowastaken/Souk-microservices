<?php

namespace Database\Seeders;

use App\Models\Abonnement;
use App\Models\Boutique;
use App\Models\Loyer;
use App\Models\Marche;
use Illuminate\Database\Seeder;

/**
 * Jeu de démonstration de la phase 2 (marche).
 *
 * Les identifiants 2, 3 et 4 référencent des comptes créés par le seeder
 * d'auth-users (responsable, marchand 1, marchand 2). Aucune FK croisée :
 * ce sont de simples BIGINT validés applicativement.
 *
 * Seeder idempotent : relançable sans doublon.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $marche = Marche::updateOrCreate(
            ['nom' => 'Marché central de Casablanca'],
            [
                'ville' => 'Casablanca',
                'adresse' => 'Rue Ibn Batouta, Derb Omar',
                // Derb Omar, Casablanca (point de départ des livraisons).
                'latitude' => 33.596500,
                'longitude' => -7.610800,
                'responsable_id' => 2,
                'tolerance_poids_pct' => 2.00,
                'seuil_alerte_strikes' => 3,
                'seuil_suspension_strikes' => 5,
                'duree_strike_mois' => 6,
                'statut' => 'actif',
            ],
        );

        $boutique1 = Boutique::updateOrCreate(
            ['marche_id' => $marche->id, 'numero' => 'A1'],
            [
                'nom_commerce' => 'Prima Fruita',
                'marchand_id' => 3,
                'loyer_mensuel' => 2500.00,
                'statut' => 'occupee',
            ],
        );

        $boutique2 = Boutique::updateOrCreate(
            ['marche_id' => $marche->id, 'numero' => 'A2'],
            [
                'nom_commerce' => 'Le Jardin des Saveurs',
                'marchand_id' => 4,
                'loyer_mensuel' => 2200.00,
                'statut' => 'occupee',
            ],
        );

        // Marché 2 (Rabat) : identifiant explicite 2 pour rester aligné avec
        // auth-users (responsable 51, marchands 52/53) et stock-ventes.
        $reglagesMarche2 = [
            'nom' => 'Marché central de Rabat',
            'ville' => 'Rabat',
            'adresse' => 'Avenue Hassan II, Rabat',
            'latitude' => 34.020900,
            'longitude' => -6.841600,
            'responsable_id' => 51,
            'tolerance_poids_pct' => 2.00,
            'seuil_alerte_strikes' => 3,
            'seuil_suspension_strikes' => 5,
            'duree_strike_mois' => 6,
            'statut' => 'actif',
        ];

        $marche2 = Marche::query()->find(2);

        if ($marche2 === null) {
            $marche2 = new Marche($reglagesMarche2);
            $marche2->id = 2;
            $marche2->save();
        } else {
            $marche2->fill($reglagesMarche2)->save();
        }

        $boutiqueRabat1 = Boutique::updateOrCreate(
            ['marche_id' => $marche2->id, 'numero' => 'A1'],
            [
                'nom_commerce' => 'Souk des Primeurs',
                'marchand_id' => 52,
                'loyer_mensuel' => 2400.00,
                'statut' => 'occupee',
            ],
        );

        $boutiqueRabat2 = Boutique::updateOrCreate(
            ['marche_id' => $marche2->id, 'numero' => 'A2'],
            [
                'nom_commerce' => 'La Corbeille de Rabat',
                'marchand_id' => 53,
                'loyer_mensuel' => 2300.00,
                'statut' => 'occupee',
            ],
        );

        Abonnement::updateOrCreate(
            ['marche_id' => $marche->id, 'date_debut' => now()->startOfYear()->toDateString()],
            [
                'montant' => 12000.00,
                'date_fin' => now()->endOfYear()->toDateString(),
                'statut' => 'actif',
            ],
        );

        Abonnement::updateOrCreate(
            ['marche_id' => $marche2->id, 'date_debut' => now()->startOfYear()->toDateString()],
            [
                'montant' => 12000.00,
                'date_fin' => now()->endOfYear()->toDateString(),
                'statut' => 'actif',
            ],
        );

        foreach ([$boutique1, $boutique2, $boutiqueRabat1, $boutiqueRabat2] as $boutique) {
            Loyer::firstOrCreate(
                ['boutique_id' => $boutique->id, 'mois' => now()->startOfMonth()->toDateString()],
                ['montant' => $boutique->loyer_mensuel, 'statut' => 'a_payer'],
            );
        }

        // Historique de démonstration pour les statistiques : jamais hors local / démo.
        if (app()->environment(['local', 'demo'])) {
            $this->call(DemoStatistiquesSeeder::class);
        }
    }
}
