<?php

namespace Database\Seeders;

use App\Models\Commande;
use App\Models\Reclamation;
use App\Models\Strike;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Historique de démonstration (environnement local / démo uniquement) :
 * commandes, lignes, livraisons, paiements, réclamations et strikes sur les
 * 6 derniers mois.
 *
 * Identifiants copiés des autres seeders (aucune FK croisée) :
 *  - marché 1 (marche) ; marchands 3 et 4 (auth-users) ;
 *  - fournisseurs 1 et 2 (utilisateurs_db.fournisseurs) ;
 *  - offres 1 à 6 et produits 1 à 6 (catalogue, DatabaseSeeder).
 *
 * Idempotent : une commande est identifiée par (marchand, fournisseur, marché,
 * created_at), une réclamation par sa commande, un strike par sa réclamation.
 * Relancé le même mois, le seeder ne crée rien.
 */
class DemoStatistiquesSeeder extends Seeder
{
    private const MARCHE = '1';

    /** [marchand, fournisseur, mode de livraison] */
    private const COUPLES = [
        ['3', '1', 'livraison'],
        ['4', '1', 'retrait'],
        ['3', '2', 'livraison'],
        ['4', '2', 'retrait'],
    ];

    /** Offres du catalogue de démonstration, par fournisseur : [offre, produit, nom, prix_kg]. */
    private const OFFRES = [
        '1' => [['1', '1', 'Tomate', '7.50'], ['2', '2', 'Pomme de terre', '4.20'], ['3', '3', 'Carotte', '5.80']],
        '2' => [['4', '6', 'Orange', '6.90'], ['5', '5', 'Banane', '9.40'], ['6', '4', 'Pomme', '11.20']],
    ];

    /** Statut de chaque commande, par décalage en mois puis par couple. */
    private const STATUTS = [
        5 => ['receptionnee', 'receptionnee', 'refusee', 'receptionnee'],
        4 => ['receptionnee', 'receptionnee', 'receptionnee', 'annulee'],
        3 => ['receptionnee', 'refusee', 'receptionnee', 'receptionnee'],
        2 => ['receptionnee', 'receptionnee', 'receptionnee', 'receptionnee'],
        1 => ['receptionnee', 'livree', 'litige', 'receptionnee'],
        0 => ['en_attente', 'acceptee', 'en_preparation', 'en_livraison'],
    ];

    /**
     * Réclamations : [décalage, couple, motif, statut, poids attendu, poids reçu].
     * Une réclamation validée génère un strike (durée 6 mois, règle du marché 1).
     */
    private const RECLAMATIONS = [
        [4, 0, 'poids_manquant', 'validee', '50.000', '44.000'],
        [3, 2, 'poids_manquant', 'rejetee', '60.000', '59.000'],
        [2, 1, 'qualite', 'validee', null, null],
        [1, 0, 'qualite', 'contestee', null, null],
        [1, 2, 'poids_manquant', 'ouverte', '80.000', '70.000'],
    ];

    private const DUREE_STRIKE_MOIS = 6;

    public function run(): void
    {
        $moisCourant = CarbonImmutable::now()->startOfMonth();
        $commandes = [];

        DB::transaction(function () use ($moisCourant, &$commandes) {
            foreach (self::STATUTS as $decalage => $statuts) {
                foreach (self::COUPLES as $index => [$marchandId, $fournisseurId, $mode]) {
                    $creeLe = $this->dateDuMois($moisCourant, $decalage, 2 + $index * 6);

                    $commandes[$decalage][$index] = $this->commande(
                        $marchandId,
                        $fournisseurId,
                        $mode,
                        $statuts[$index],
                        $creeLe,
                        10 * ($index + 1) + 5 * $decalage,
                    );
                }
            }

            foreach (self::RECLAMATIONS as [$decalage, $index, $motif, $statut, $attendu, $recu]) {
                $this->reclamation($commandes[$decalage][$index], $motif, $statut, $attendu, $recu);
            }
        });
    }

    /**
     * Date du mois (décalage) au jour donné, 9 h. Une date encore future du mois
     * courant est ramenée au 1er du mois (00 h + quelques minutes) : la valeur
     * reste stable tout le mois, ce qui garantit l'idempotence.
     */
    private function dateDuMois(CarbonImmutable $moisCourant, int $decalage, int $jour): CarbonImmutable
    {
        $date = $moisCourant->subMonthsNoOverflow($decalage)->addDays($jour - 1)->setTime(9, 0);

        return $date->isFuture() ? $moisCourant->addMinutes($jour) : $date;
    }

    private function commande(
        string $marchandId,
        string $fournisseurId,
        string $mode,
        string $statut,
        CarbonImmutable $creeLe,
        int $quantiteBase,
    ): Commande {
        $existante = Commande::query()
            ->where('marchand_id', $marchandId)
            ->where('fournisseur_id', $fournisseurId)
            ->where('marche_id', self::MARCHE)
            ->where('created_at', $creeLe->toDateTimeString())
            ->first();

        if ($existante) {
            return $existante;
        }

        $offres = array_slice(self::OFFRES[$fournisseurId], $quantiteBase % 2, 2);
        $receptionnee = in_array($statut, ['receptionnee', 'litige'], true);

        $lignes = [];
        $montant = '0.00';

        foreach ($offres as $rang => [$offreId, $produitId, $nom, $prix]) {
            $quantite = number_format($quantiteBase + 15 * $rang, 3, '.', '');
            $montant = bcadd($montant, bcmul($quantite, $prix, 2), 2);

            $lignes[] = [
                'offre_id' => $offreId,
                'produit_id' => $produitId,
                'produit_nom' => $nom,
                'quantite_kg' => $quantite,
                'prix_kg' => $prix,
                'quantite_recue_kg' => $receptionnee ? $quantite : null,
            ];
        }

        $paye = in_array($statut, ['receptionnee', 'livree'], true);

        $commande = new Commande([
            'marchand_id' => $marchandId,
            'fournisseur_id' => $fournisseurId,
            'marche_id' => self::MARCHE,
            'mode_livraison' => $mode,
            'date_souhaitee' => $creeLe->addDays(2)->toDateString(),
            'statut' => $statut,
            'statut_paiement' => $paye ? 'paye' : ($statut === 'litige' ? 'partiel' : 'non_paye'),
            'montant_total' => $montant,
        ]);
        $commande->forceFill([
            'created_at' => $creeLe->toDateTimeString(),
            'updated_at' => $creeLe->addDays(3)->min(CarbonImmutable::now())->toDateTimeString(),
        ])->save();

        $commande->lignes()->createMany($lignes);

        $commande->livraison()->create([
            'mode' => $mode,
            'adresse' => $mode === 'livraison' ? 'Marché central de Casablanca, boutique A1' : null,
            'date_prevue' => $creeLe->addDays(2)->toDateString(),
            'date_reelle' => $paye || $receptionnee ? $creeLe->addDays(2)->toDateString() : null,
            'statut' => match ($statut) {
                'receptionnee', 'livree', 'litige' => 'terminee',
                'en_livraison' => 'en_cours',
                default => 'planifiee',
            },
        ]);

        if ($paye || $statut === 'litige') {
            $commande->paiements()->create([
                'montant' => $paye ? $montant : bcdiv($montant, '2', 2),
                'mode' => $mode === 'livraison' ? 'virement' : 'especes',
                'date_paiement' => $creeLe->addDays(3)->min(CarbonImmutable::now())->toDateString(),
            ]);
        }

        return $commande;
    }

    private function reclamation(Commande $commande, string $motif, string $statut, ?string $attendu, ?string $recu): void
    {
        $reclamation = Reclamation::query()->where('commande_id', $commande->id)->first();

        if (! $reclamation) {
            $creeLe = CarbonImmutable::parse($commande->created_at)->addDays(3)->min(CarbonImmutable::now());

            $reclamation = new Reclamation([
                'commande_id' => $commande->id,
                'motif' => $motif,
                'description' => $motif === 'qualite' ? 'Produits abîmés à la livraison.' : 'Écart de poids constaté à la réception.',
                'poids_attendu_kg' => $attendu,
                'poids_recu_kg' => $recu,
                'ecart_pct' => $attendu !== null ? bcmul(bcdiv(bcsub($attendu, $recu, 3), $attendu, 6), '100', 2) : null,
                'statut' => $statut,
                'reponse_fournisseur' => in_array($statut, ['contestee', 'rejetee'], true) ? 'Poids vérifié au départ.' : null,
                'traitee_par' => in_array($statut, ['validee', 'rejetee'], true) ? '2' : null,
            ]);
            $reclamation->forceFill(['created_at' => $creeLe->toDateTimeString()])->save();
        }

        if ($reclamation->statut !== 'validee') {
            return;
        }

        $dateStrike = CarbonImmutable::parse($reclamation->created_at)->addDay()->min(CarbonImmutable::now())->startOfDay();

        Strike::firstOrCreate(
            ['reclamation_id' => $reclamation->id],
            [
                'fournisseur_id' => $commande->fournisseur_id,
                'marche_id' => $commande->marche_id,
                'date_strike' => $dateStrike->toDateString(),
                'date_expiration' => $dateStrike->addMonthsNoOverflow(self::DUREE_STRIKE_MOIS)->toDateString(),
                'statut' => 'actif',
            ],
        );
    }
}
