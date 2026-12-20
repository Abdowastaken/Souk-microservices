<?php

namespace Database\Seeders;

use App\Models\MouvementStock;
use App\Models\Stock;
use App\Models\Vente;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Historique de démonstration (environnement local / démo uniquement) :
 * stocks et ventes de détail des marchands 3, 4 (marché 1) et 52, 53
 * (marché 2) d'auth-users sur les 6 derniers mois. Produits 1 à 6 du
 * catalogue de démonstration.
 *
 * Idempotent : un stock est identifié par (marchand, produit) et n'est jamais
 * recréé ; une vente par (marchand, created_at). Les quantités en stock ne
 * sont pas décrémentées par cet historique.
 */
class DemoStatistiquesSeeder extends Seeder
{
    /** Marché de chaque marchand de démonstration (comptes auth-users). */
    private const MARCHES = [
        '3' => '1',
        '4' => '1',
        '52' => '2',
        '53' => '2',
    ];

    /** marchand => [produit_id, nom, quantité, prix de vente, seuil d'alerte] */
    private const STOCKS = [
        '3' => [
            ['1', 'Tomate', '120.000', '9.00', '20.000'],
            ['2', 'Pomme de terre', '8.000', '5.50', '15.000'],
            ['3', 'Carotte', '30.000', '6.50', '10.000'],
            ['6', 'Orange', '60.000', '8.50', '10.000'],
        ],
        '4' => [
            ['1', 'Tomate', '25.000', '9.50', '10.000'],
            ['4', 'Pomme', '5.000', '14.00', '10.000'],
            ['5', 'Banane', '45.000', '12.00', '10.000'],
            ['6', 'Orange', '60.000', '8.00', '10.000'],
        ],
        '52' => [
            ['1', 'Tomate', '50.000', '9.50', '10.000'],
            ['2', 'Pomme de terre', '40.000', '5.00', '10.000'],
            ['3', 'Carotte', '6.000', '6.00', '12.000'],
            ['6', 'Orange', '55.000', '8.00', '10.000'],
        ],
        '53' => [
            ['1', 'Tomate', '25.000', '9.20', '10.000'],
            ['4', 'Pomme', '35.000', '13.50', '8.000'],
            ['5', 'Banane', '4.000', '11.50', '10.000'],
            ['6', 'Orange', '70.000', '8.20', '12.000'],
        ],
    ];

    /** Statuts hors "confirmee" (exclus des statistiques) : [marchand, décalage, rang]. */
    private const NON_CONFIRMEES = [
        ['3', 4, 0, 'annulee'],
        ['4', 2, 0, 'brouillon'],
    ];

    public function run(): void
    {
        $moisCourant = CarbonImmutable::now()->startOfMonth();

        DB::transaction(function () use ($moisCourant) {
            foreach (self::STOCKS as $marchandId => $stocks) {
                $marcheId = self::MARCHES[$marchandId];
                $modeles = [];

                foreach ($stocks as [$produitId, $nom, $quantite, $prix, $seuil]) {
                    $stock = Stock::firstOrCreate(
                        ['marchand_id' => $marchandId, 'produit_id' => $produitId],
                        [
                            'marche_id' => $marcheId,
                            'produit_nom' => $nom,
                            'quantite_kg' => $quantite,
                            'prix_vente_kg' => $prix,
                            'seuil_alerte_kg' => $seuil,
                        ],
                    );

                    // Stocks existants d'avant SOUK-36 : marché, seuil et valeurs
                    // positives manquantes sont complétés (les quantités déjà
                    // présentes et positives sont préservées).
                    $maj = [];

                    if ((string) $stock->marche_id !== $marcheId) {
                        $maj['marche_id'] = $marcheId;
                    }

                    if ((string) $stock->produit_nom !== $nom) {
                        $maj['produit_nom'] = $nom;
                    }

                    if (bccomp((string) $stock->quantite_kg, '0', 3) <= 0) {
                        $maj['quantite_kg'] = $quantite;
                    }

                    if (bccomp((string) $stock->prix_vente_kg, '0', 2) <= 0) {
                        $maj['prix_vente_kg'] = $prix;
                    }

                    if (bccomp((string) $stock->seuil_alerte_kg, '0', 3) <= 0) {
                        $maj['seuil_alerte_kg'] = $seuil;
                    }

                    if ($maj !== []) {
                        $stock->update($maj);
                        $stock->refresh();
                    }

                    $modeles[] = $stock;
                }

                for ($decalage = 5; $decalage >= 0; $decalage--) {
                    $nombre = 3 + ($decalage + (int) $marchandId) % 3;

                    for ($rang = 0; $rang < $nombre; $rang++) {
                        $this->vente($marchandId, $modeles, $moisCourant, $decalage, $rang);
                    }
                }
            }
        });
    }

    /**
     * @param  array<int, Stock>  $stocks
     */
    private function vente(string $marchandId, array $stocks, CarbonImmutable $moisCourant, int $decalage, int $rang): void
    {
        $creeLe = $moisCourant->subMonthsNoOverflow($decalage)->addDays(2 + $rang * 5)->setTime(17, 0);

        if ($creeLe->isFuture()) {
            // Valeur stable tout le mois courant (idempotence).
            $creeLe = $moisCourant->addMinutes(10 + $rang);
        }

        $existe = Vente::query()
            ->where('marchand_id', $marchandId)
            ->where('created_at', $creeLe->toDateTimeString())
            ->exists();

        if ($existe) {
            return;
        }

        $statut = 'confirmee';

        foreach (self::NON_CONFIRMEES as [$marchand, $mois, $position, $autreStatut]) {
            if ($marchand === $marchandId && $mois === $decalage && $position === $rang) {
                $statut = $autreStatut;
            }
        }

        // 1 ou 2 lignes, produits et quantités déterministes.
        $lignes = [];
        $total = '0.00';

        for ($i = 0; $i <= ($rang + $decalage) % 2; $i++) {
            $stock = $stocks[($rang + $i + $decalage) % count($stocks)];
            $quantite = number_format(2 + (($rang * 3 + $decalage + $i * 2) % 7), 3, '.', '');
            $total = bcadd($total, bcmul($quantite, (string) $stock->prix_vente_kg, 2), 2);
            $lignes[] = ['stock' => $stock, 'quantite_kg' => $quantite, 'prix_kg' => (string) $stock->prix_vente_kg];
        }

        $vente = new Vente([
            'marchand_id' => $marchandId,
            'total' => $total,
            'statut' => $statut,
            'confirmee_le' => $statut === 'confirmee' ? $creeLe->addMinutes(5)->toDateTimeString() : null,
        ]);
        $vente->forceFill(['created_at' => $creeLe->toDateTimeString()])->save();

        foreach ($lignes as $ligne) {
            $vente->lignes()->create([
                'stock_id' => $ligne['stock']->id,
                'quantite_kg' => $ligne['quantite_kg'],
                'prix_kg' => $ligne['prix_kg'],
            ]);

            if ($statut === 'confirmee') {
                $mouvement = new MouvementStock([
                    'stock_id' => $ligne['stock']->id,
                    'type' => 'vente',
                    'quantite_kg' => '-'.$ligne['quantite_kg'],
                    'reference_type' => 'vente',
                    'reference_id' => $vente->id,
                    'motif' => 'Historique de démonstration',
                ]);
                $mouvement->forceFill(['created_at' => $creeLe->addMinutes(5)->toDateTimeString()])->save();
            }
        }
    }
}
