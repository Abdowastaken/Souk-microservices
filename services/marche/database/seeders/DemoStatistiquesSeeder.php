<?php

namespace Database\Seeders;

use App\Models\Boutique;
use App\Models\Loyer;
use App\Models\Marche;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Historique de démonstration (environnement local / démo uniquement) pour le
 * marché central : boutiques libres et loyers des 5 mois précédents.
 * Les boutiques A1 / A2 (marchands 3 et 4) et le loyer du mois courant
 * viennent de DatabaseSeeder.
 *
 * Idempotent : (marche, numero) pour les boutiques, (boutique, mois) pour les
 * loyers (contrainte uq_loyers_boutique_mois) ; un loyer existant n'est jamais
 * modifié.
 */
class DemoStatistiquesSeeder extends Seeder
{
    /** Boutiques sans marchand. */
    private const BOUTIQUES_LIBRES = [
        ['A3', 1800.00],
        ['A4', 1800.00],
        ['B1', 3000.00],
    ];

    /**
     * Statut des loyers par décalage en mois : [boutique A1, boutique A2].
     */
    private const LOYERS = [
        5 => ['paye', 'paye'],
        4 => ['paye', 'paye'],
        3 => ['paye', 'en_retard'],
        2 => ['paye', 'paye'],
        1 => ['paye', 'en_retard'],
    ];

    public function run(): void
    {
        $marche = Marche::where('nom', 'Marché central de Casablanca')->first();

        if (! $marche) {
            return;
        }

        foreach (self::BOUTIQUES_LIBRES as [$numero, $loyer]) {
            Boutique::firstOrCreate(
                ['marche_id' => $marche->id, 'numero' => $numero],
                ['loyer_mensuel' => $loyer, 'marchand_id' => null, 'statut' => 'libre'],
            );
        }

        $boutiques = [
            Boutique::where('marche_id', $marche->id)->where('numero', 'A1')->first(),
            Boutique::where('marche_id', $marche->id)->where('numero', 'A2')->first(),
        ];

        $moisCourant = CarbonImmutable::now()->startOfMonth();

        foreach (self::LOYERS as $decalage => $statuts) {
            $mois = $moisCourant->subMonthsNoOverflow($decalage);

            foreach ($boutiques as $index => $boutique) {
                if (! $boutique) {
                    continue;
                }

                $statut = $statuts[$index];

                Loyer::firstOrCreate(
                    ['boutique_id' => $boutique->id, 'mois' => $mois->toDateString()],
                    [
                        'montant' => $boutique->loyer_mensuel,
                        'statut' => $statut,
                        'date_paiement' => $statut === 'paye' ? $mois->addDays(4 + $index)->toDateString() : null,
                    ],
                );
            }
        }
    }
}
