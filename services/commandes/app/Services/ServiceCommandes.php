<?php

namespace App\Services;

use App\Events\CommandeReceptionnee;
use App\Exceptions\ConflitMetier;
use App\Models\Commande;
use App\Models\LigneCommande;
use App\Models\Paiement;
use App\Models\Reclamation;
use App\Support\Metriques;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie d'une commande : création, acceptation (réservation du stock
 * chez catalogue), transitions logistiques, réception, paiements et annulation.
 *
 * Aucune jointure inter-bases : les données catalogue sont copiées dans la
 * commande, et les appels de réservation passent par l'API interne de
 * catalogue avec un timeout court.
 */
class ServiceCommandes
{
    /** Statuts pour lesquels une annulation est définitivement impossible. */
    private const STATUTS_NON_ANNULABLES = [
        'en_livraison',
        'prete_a_recuperer',
        'livree',
        'receptionnee',
        'litige',
        'refusee',
        'annulee',
    ];

    /** Statuts pour lesquels un paiement est accepté. */
    private const STATUTS_PAYABLES = [
        'acceptee',
        'en_preparation',
        'en_livraison',
        'prete_a_recuperer',
        'livree',
        'receptionnee',
        'litige',
    ];

    public function __construct(
        private readonly ClientCatalogue $catalogue,
    ) {}

    /**
     * @param  array{mode_livraison: string, date_souhaitee?: string|null, adresse?: string|null, lignes: array<int, array{offre_id: int|string, quantite_kg: string|int|float}>}  $donnees
     */
    public function creer(array $donnees, string $marchandId, string $marcheId): Commande
    {
        $offres = $this->catalogue->offresLot(array_map(
            fn (array $ligne) => $ligne['offre_id'],
            $donnees['lignes'],
        ));

        $parId = [];

        foreach ($offres as $offre) {
            $parId[(string) $offre['id']] = $offre;
        }

        $fournisseurId = null;
        $lignes = [];
        $total = '0.00';

        foreach ($donnees['lignes'] as $ligne) {
            $offreId = (string) $ligne['offre_id'];

            if (! isset($parId[$offreId])) {
                throw new ConflitMetier('Offre introuvable : '.$offreId.'.', 'offre_introuvable', 422);
            }

            $offre = $parId[$offreId];
            $fournisseurOffre = (string) $offre['fournisseur_id'];

            if ($fournisseurId === null) {
                $fournisseurId = $fournisseurOffre;
            } elseif ($fournisseurId !== $fournisseurOffre) {
                throw new ConflitMetier(
                    'Une commande ne peut concerner qu’un seul fournisseur.',
                    'fournisseurs_multiples',
                    422,
                );
            }

            if (($offre['statut'] ?? null) !== 'active') {
                throw new ConflitMetier(
                    'L’offre « '.($offre['produit']['nom'] ?? $offreId).' » n’est plus disponible.',
                    'offre_indisponible',
                    422,
                );
            }

            $quantite = Montant::quantite((string) $ligne['quantite_kg']);
            $minimum = Montant::quantite((string) ($offre['quantite_min_kg'] ?? '0'));

            if (bccomp($quantite, $minimum, 3) < 0) {
                throw new ConflitMetier(
                    'La quantité minimale pour « '.($offre['produit']['nom'] ?? $offreId).' » est de '.$minimum.' kg.',
                    'quantite_minimum_non_atteinte',
                    422,
                );
            }

            $prix = (string) $offre['prix_kg'];
            $total = bcadd($total, bcmul($quantite, $prix, 2), 2);

            $lignes[] = [
                'offre_id' => $offreId,
                'produit_id' => (string) $offre['produit_id'],
                'produit_nom' => (string) ($offre['produit']['nom'] ?? 'Produit '.$offre['produit_id']),
                'quantite_kg' => $quantite,
                'prix_kg' => $prix,
            ];
        }

        if ($fournisseurId === null) {
            throw new ConflitMetier('La commande doit contenir au moins une offre valide.', 'commande_vide', 422);
        }

        $commande = DB::transaction(function () use ($donnees, $marchandId, $marcheId, $fournisseurId, $lignes, $total) {
            $commande = Commande::create([
                'marchand_id' => $marchandId,
                'fournisseur_id' => $fournisseurId,
                'marche_id' => $marcheId,
                'mode_livraison' => $donnees['mode_livraison'],
                'date_souhaitee' => $donnees['date_souhaitee'] ?? null,
                'statut' => 'en_attente',
                'statut_paiement' => 'non_paye',
                'montant_total' => Montant::arrondir($total),
            ]);

            foreach ($lignes as $ligne) {
                $commande->lignes()->create($ligne);
            }

            $commande->livraison()->create([
                'mode' => $donnees['mode_livraison'],
                'adresse' => $donnees['adresse'] ?? null,
                'date_prevue' => $donnees['date_souhaitee'] ?? null,
                'statut' => 'planifiee',
            ]);

            return $commande->load(['lignes', 'livraison', 'paiements', 'reclamations']);
        });

        Metriques::incrementer('orders_created_total');

        return $commande;
    }

    /**
     * Acceptation par le fournisseur : chaque ligne est réservée dans
     * catalogue. Si une réservation échoue (stock insuffisant, fournisseur
     * bloqué), toutes les réservations de la commande sont libérées et la
     * commande reste en_attente : le marchand reçoit un 422.
     */
    public function accepter(Commande $commande): Commande
    {
        if ($commande->statut === 'acceptee') {
            return $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);
        }

        if ($commande->statut !== 'en_attente') {
            throw new ConflitMetier(
                'Seule une commande en attente peut être acceptée (statut actuel : '.$commande->statut.').',
                'transition_invalide',
                409,
            );
        }

        try {
            foreach ($commande->lignes as $ligne) {
                $this->catalogue->reserver(
                    (string) $commande->id,
                    (string) $ligne->offre_id,
                    (string) $ligne->quantite_kg,
                    $commande->marche_id !== null ? (string) $commande->marche_id : null,
                );
            }
        } catch (\Throwable $exception) {
            $this->libererSansEchouer((string) $commande->id);

            throw $exception;
        }

        try {
            $commande->update(['statut' => 'acceptee']);
        } catch (\Throwable $exception) {
            $this->libererSansEchouer((string) $commande->id);

            throw $exception;
        }

        $commande = $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);

        app(EvenementsClient::class)->acceptee($commande);

        return $commande;
    }

    public function refuser(Commande $commande): Commande
    {
        if ($commande->statut === 'refusee') {
            return $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);
        }

        if ($commande->statut !== 'en_attente') {
            throw new ConflitMetier(
                'Seule une commande en attente peut être refusée (statut actuel : '.$commande->statut.').',
                'transition_invalide',
                409,
            );
        }

        $commande->update(['statut' => 'refusee']);

        $commande = $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);

        app(EvenementsClient::class)->annulee($commande);

        return $commande;
    }

    /**
     * Fait avancer la commande dans le tunnel logistique.
     *
     * - en_preparation : acceptee
     * - en_livraison : en_preparation, mode livraison
     * - prete_a_recuperer : en_preparation, mode retrait
     * - livree : en_livraison ou prete_a_recuperer
     */
    public function transition(Commande $commande, string $cible): Commande
    {
        if ($commande->statut === $cible) {
            return $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);
        }

        $precedent = match ($cible) {
            'en_preparation' => ['acceptee'],
            'en_livraison' => ['en_preparation'],
            'prete_a_recuperer' => ['en_preparation'],
            'livree' => ['en_livraison', 'prete_a_recuperer'],
            default => throw new ConflitMetier('Transition inconnue.', 'transition_invalide', 409),
        };

        if (! in_array($commande->statut, $precedent, true)) {
            throw new ConflitMetier(
                'Transition impossible de « '.$commande->statut.' » vers « '.$cible.' ».',
                'transition_invalide',
                409,
            );
        }

        if ($cible === 'en_livraison' && $commande->mode_livraison !== 'livraison') {
            throw new ConflitMetier(
                'Cette commande est en retrait : elle doit être marquée « prête à récupérer ».',
                'mode_retrait',
                422,
            );
        }

        if ($cible === 'prete_a_recuperer' && $commande->mode_livraison !== 'retrait') {
            throw new ConflitMetier(
                'Cette commande est en livraison : elle doit être expédiée.',
                'mode_livraison',
                422,
            );
        }

        return DB::transaction(function () use ($commande, $cible) {
            $commande->update(['statut' => $cible]);

            $livraison = $commande->livraison;

            if ($livraison) {
                $miseAJour = match ($cible) {
                    'en_livraison', 'prete_a_recuperer' => ['statut' => 'en_cours'],
                    'livree' => ['statut' => 'terminee', 'date_reelle' => now()->toDateString()],
                    default => [],
                };

                if ($miseAJour !== []) {
                    $livraison->update($miseAJour);
                }
            }

            return $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);
        });
    }

    /**
     * Annulation.
     *
     * - en_attente : le marchand annule librement ;
     * - acceptee / en_preparation : seul le fournisseur peut approuver
     *   l'annulation (le marchand reçoit un 409 l'invitant à demander son
     *   accord) ;
     * - dès l'expédition, l'annulation est interdite.
     *
     * Toute annulation après acceptation libère les réservations catalogue.
     */
    public function annuler(Commande $commande, bool $parFournisseur): Commande
    {
        if ($commande->statut === 'annulee') {
            return $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);
        }

        if (in_array($commande->statut, self::STATUTS_NON_ANNULABLES, true)) {
            throw new ConflitMetier(
                'Cette commande ne peut plus être annulée (statut : '.$commande->statut.').',
                'annulation_impossible',
                409,
            );
        }

        if ($commande->statut === 'en_attente') {
            $commande->update(['statut' => 'annulee']);

            $commande = $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);

            app(EvenementsClient::class)->annulee($commande);

            return $commande;
        }

        if (! $parFournisseur) {
            throw new ConflitMetier(
                'Cette commande a été acceptée : l’annulation requiert l’accord du fournisseur.',
                'approbation_fournisseur_requise',
                409,
            );
        }

        // Libérer d'abord les réservations : si catalogue est indisponible,
        // l'annulation échoue et la commande reste dans son état initial.
        $this->catalogue->liberer((string) $commande->id);

        $commande->update(['statut' => 'annulee']);

        $commande = $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);

        app(EvenementsClient::class)->annulee($commande);

        return $commande;
    }

    /**
     * Réception par le marchand. Les lignes non conformes créent des
     * réclamations et basculent la commande en litige. L'événement
     * commande.receptionnee est publié dans tous les cas avec les quantités
     * réellement reçues, pour alimenter le stock du marchand.
     *
     * @param  array<int, array{ligne_id: int|string, quantite_recue_kg: string|int|float, motif?: string|null, description?: string|null, photo_url?: string|null}>  $lignesRecues
     */
    public function receptionner(Commande $commande, array $lignesRecues): Commande
    {
        if ($commande->statut !== 'livree') {
            throw new ConflitMetier(
                'La réception n’est possible qu’après la livraison (statut actuel : '.$commande->statut.').',
                'transition_invalide',
                409,
            );
        }

        $commande->load('lignes');

        /** @var array<string, LigneCommande> $parId */
        $parId = $commande->lignes->keyBy(fn (LigneCommande $ligne) => (string) $ligne->id)->all();

        foreach ($lignesRecues as $ligneRecue) {
            if (! isset($parId[(string) $ligneRecue['ligne_id']])) {
                throw new ConflitMetier(
                    'La ligne '.$ligneRecue['ligne_id'].' n’appartient pas à cette commande.',
                    'ligne_inconnue',
                    422,
                );
            }
        }

        if (count($lignesRecues) !== count($parId)) {
            throw new ConflitMetier(
                'Toutes les lignes de la commande doivent être réceptionnées.',
                'lignes_incompletes',
                422,
            );
        }

        $aDesReclamations = false;

        DB::transaction(function () use ($commande, $lignesRecues, $parId, &$aDesReclamations) {
            foreach ($lignesRecues as $ligneRecue) {
                /** @var LigneCommande $ligne */
                $ligne = $parId[(string) $ligneRecue['ligne_id']];
                $attendu = Montant::quantite((string) $ligne->quantite_kg);
                $recu = Montant::quantite((string) $ligneRecue['quantite_recue_kg']);

                $ligne->update(['quantite_recue_kg' => $recu]);

                $motif = $ligneRecue['motif'] ?? null;

                if ($motif === null && bccomp($recu, $attendu, 3) < 0) {
                    $motif = 'poids_manquant';
                }

                if ($motif === null) {
                    continue;
                }

                $aDesReclamations = true;

                $ecart = bcsub($attendu, $recu, 6);

                if (bccomp($ecart, '0', 6) < 0) {
                    $ecart = '0';
                }

                $ecartPct = bccomp($attendu, '0', 3) > 0
                    ? Montant::arrondir(bcdiv(bcmul($ecart, '100', 6), $attendu, 4))
                    : '0.00';

                Reclamation::create([
                    'commande_id' => $commande->id,
                    'motif' => $motif,
                    'description' => $ligneRecue['description']
                        ?? 'Écart constaté à la réception de « '.$ligne->produit_nom.' ».',
                    'poids_attendu_kg' => $attendu,
                    'poids_recu_kg' => $recu,
                    'ecart_pct' => $ecartPct,
                    'photo_url' => $ligneRecue['photo_url'] ?? null,
                    'statut' => 'ouverte',
                ]);
            }

            $commande->update([
                'statut' => $aDesReclamations ? 'litige' : 'receptionnee',
            ]);
        });

        $commande->refresh()->load('lignes');

        $lignesEvenement = $commande->lignes
            ->filter(fn (LigneCommande $ligne) => bccomp((string) $ligne->quantite_recue_kg, '0', 3) > 0)
            ->map(fn (LigneCommande $ligne) => [
                'produit_id' => (string) $ligne->produit_id,
                'produit_nom' => (string) $ligne->produit_nom,
                'quantite_recue_kg' => (string) $ligne->quantite_recue_kg,
                'prix_kg' => (string) $ligne->prix_kg,
            ])
            ->values()
            ->all();

        event(new CommandeReceptionnee(
            (string) $commande->id,
            (string) $commande->marchand_id,
            (string) $commande->marche_id,
            $lignesEvenement,
        ));

        return $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations']);
    }

    /**
     * @param  array{montant: string|int|float, mode: string, date_paiement?: string|null}  $donnees
     */
    public function enregistrerPaiement(Commande $commande, array $donnees): Paiement
    {
        if (! in_array($commande->statut, self::STATUTS_PAYABLES, true)) {
            throw new ConflitMetier(
                'Aucun paiement ne peut être enregistré pour une commande au statut « '.$commande->statut.' ».',
                'paiement_impossible',
                409,
            );
        }

        return DB::transaction(function () use ($commande, $donnees) {
            /** @var Commande $verrou */
            $verrou = Commande::query()->lockForUpdate()->findOrFail($commande->id);

            $dejaPaye = '0.00';

            foreach ($verrou->paiements()->get() as $paiement) {
                $dejaPaye = bcadd($dejaPaye, (string) $paiement->montant, 2);
            }

            $montant = Montant::arrondir((string) $donnees['montant']);
            $nouveauTotal = bcadd($dejaPaye, $montant, 2);

            if (bccomp($nouveauTotal, (string) $verrou->montant_total, 2) > 0) {
                throw new ConflitMetier(
                    'Le paiement dépasse le montant restant dû ('.$verrou->montant_total.' au total, '.$dejaPaye.' déjà payé).',
                    'montant_depasse',
                    422,
                );
            }

            $paiement = $verrou->paiements()->create([
                'montant' => $montant,
                'mode' => $donnees['mode'],
                'date_paiement' => $donnees['date_paiement'] ?? now()->toDateString(),
            ]);

            $statut = bccomp($nouveauTotal, '0', 2) === 0
                ? 'non_paye'
                : (bccomp($nouveauTotal, (string) $verrou->montant_total, 2) >= 0 ? 'paye' : 'partiel');

            $verrou->update(['statut_paiement' => $statut]);

            return $paiement;
        });
    }

    private function libererSansEchouer(string $commandeId): void
    {
        try {
            $this->catalogue->liberer($commandeId);
        } catch (\Throwable) {
            // La libération est une compensation : on ne masque pas l'erreur
            // d'origine (refus de réservation) par une indisponibilité tierce.
        }
    }
}
