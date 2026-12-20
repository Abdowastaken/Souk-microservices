<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\CommandeClient;
use App\Models\HistoriqueCommandeClient;
use App\Support\Metriques;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Commande d'un client chez un marchand (SOUK-36) : validation du panier
 * (une commande par marchand d'un même marché), machine à états, sort du
 * stock réservé.
 *
 * Toute transition passe par transitionner() : verrou de ligne, contrôle de
 * la table TRANSITIONS (statut de départ ET rôle), historique, effets de bord
 * (stock, événements) dans la même transaction. Une transition interdite
 * renvoie 409 transition_invalide.
 *
 * Stock :
 *  - réservé à la validation (appel synchrone à stock-ventes) ; si l'écriture
 *    de la commande échoue ensuite, libération compensatoire ;
 *  - remis en vente automatiquement pour un refus ou une annulation (client
 *    ou marchand) avant la prise en charge par le livreur ;
 *  - après un échec de livraison, rien n'est remis en vente : le marchand
 *    décide (remettre_en_stock ou perte), une seule fois.
 *
 * Livraison : « Prête » exige un marché géolocalisé (fiche interne de
 * marche) ; l'événement commande.prete_a_livrer porte le point de départ, la
 * destination choisie par le client et les frais. Les étapes reçues de
 * livraison (livreur trouvé, en route, arrivé, sans livreur) sont copiées
 * dans livraison_etape, jamais la position du livreur.
 */
class ServiceCommandesClient
{
    /**
     * action => [statuts de départ, statut cible, rôles autorisés].
     * « systeme » : événement de livraison consommé sur RabbitMQ.
     *
     * @var array<string, array{de: array<int, string>, vers: string|null, roles: array<int, string>}>
     */
    public const TRANSITIONS = [
        'accepter' => ['de' => ['en_attente'], 'vers' => 'acceptee', 'roles' => ['marchand']],
        'refuser' => ['de' => ['en_attente'], 'vers' => 'refusee', 'roles' => ['marchand']],
        'annuler_client' => ['de' => ['en_attente'], 'vers' => 'annulee', 'roles' => ['client']],
        'preparer' => ['de' => ['acceptee'], 'vers' => 'en_preparation', 'roles' => ['marchand']],
        // Cible selon le mode : prete_a_recuperer (retrait) ou prete_a_livrer (livraison).
        'prete' => ['de' => ['en_preparation'], 'vers' => null, 'roles' => ['marchand']],
        'retrait_effectue' => ['de' => ['prete_a_recuperer'], 'vers' => 'retiree', 'roles' => ['marchand']],
        'annuler_marchand' => [
            'de' => ['acceptee', 'en_preparation', 'prete_a_recuperer', 'prete_a_livrer'],
            'vers' => 'annulee',
            'roles' => ['marchand'],
        ],
        'livraison_demarree' => ['de' => ['prete_a_livrer'], 'vers' => 'en_livraison', 'roles' => ['systeme']],
        'livree' => ['de' => ['prete_a_livrer', 'en_livraison'], 'vers' => 'livree', 'roles' => ['systeme']],
        'echec_livraison' => ['de' => ['prete_a_livrer', 'en_livraison'], 'vers' => 'annulee', 'roles' => ['systeme']],
    ];

    /** Actions qui remettent le stock en vente automatiquement. */
    private const LIBERENT_LE_STOCK = ['refuser', 'annuler_client', 'annuler_marchand'];

    public function __construct(
        private readonly ServicePanier $panier,
        private readonly ClientStock $stock,
        private readonly ClientAuthUsers $authUsers,
        private readonly EvenementsCommandeClient $evenements,
        private readonly ClientMarche $marches,
    ) {}

    /** Étapes reçues de livraison => statuts de commande où elles s'appliquent. */
    private const ETAPES = [
        'vers_marche' => ['prete_a_livrer'],
        'sans_livreur' => ['prete_a_livrer'],
        'recherche' => ['prete_a_livrer'],
        'arrive' => ['en_livraison'],
    ];

    /**
     * Valide le panier du client : UNE commande par marchand, tous du même
     * marché (règle du panier). Chaque commande garde son marchand, sa
     * réservation de stock, ses frais de livraison et sa course : la machine
     * à états, la décision de stock et le contrat de livraison ne changent pas.
     *
     * Tout ou rien : les commandes sont créées dans une seule transaction ; si
     * une réservation ou une écriture échoue, les réservations déjà faites
     * sont libérées et le panier reste intact.
     *
     * @param  array{mode_reception: string, telephone_contact: string, adresse_livraison?: string|null, ville?: string|null, note?: string|null, date_souhaitee?: string|null}  $donnees
     * @return array<int, CommandeClient>
     */
    public function valider(string $clientId, array $donnees): array
    {
        ['panier' => $panier, 'lignes' => $lignesPanier, 'stocks' => $stocks] = $this->panier->pourValidation($clientId);

        if ($panier === null || $lignesPanier->isEmpty()) {
            throw new ConflitMetier('Votre panier est vide.', 'panier_vide', 422);
        }

        /** @var array<string, array{marche_id: string|null, sous_total: string, lignes: array<int, array<string, string>>}> $groupes */
        $groupes = [];
        $marchePanier = null;
        $manquants = [];

        foreach ($lignesPanier as $ligne) {
            $stockId = (string) $ligne->stock_id;
            $stock = $stocks[$stockId] ?? null;
            $quantite = Montant::quantite((string) $ligne->quantite_kg);
            $cle = $stock !== null ? ServicePanier::cleMarche($stock) : null;
            $marchePanier ??= $cle;

            if ($stock === null || $cle !== $marchePanier) {
                throw new ConflitMetier(
                    'Un produit de votre panier n’est plus disponible dans ce marché.',
                    'stock_introuvable',
                    422,
                );
            }

            if (bccomp($quantite, Montant::quantite((string) $stock['quantite_kg']), 3) > 0) {
                $manquants[] = [
                    'stock_id' => $stockId,
                    'produit_nom' => (string) $stock['produit_nom'],
                    'demande_kg' => $quantite,
                    'disponible_kg' => Montant::quantite((string) $stock['quantite_kg']),
                ];
            }

            $marchandId = (string) $stock['marchand_id'];
            $prix = Montant::arrondir((string) $stock['prix_vente_kg']);
            $groupes[$marchandId] ??= ['marche_id' => null, 'sous_total' => '0.00', 'lignes' => []];
            $groupes[$marchandId]['sous_total'] = bcadd($groupes[$marchandId]['sous_total'], Montant::arrondir(bcmul($quantite, $prix, 3)), 2);
            $groupes[$marchandId]['marche_id'] ??= isset($stock['marche_id']) ? (string) $stock['marche_id'] : null;
            $groupes[$marchandId]['lignes'][] = [
                'stock_id' => $stockId,
                'produit_id' => (string) $stock['produit_id'],
                'produit_nom' => (string) $stock['produit_nom'],
                'quantite_kg' => $quantite,
                'prix_kg' => $prix,
            ];
        }

        if ($manquants !== []) {
            throw new ConflitMetier(
                'Stock insuffisant : '.implode(', ', array_map(fn (array $m) => $m['produit_nom'], $manquants)).'.',
                'stock_insuffisant',
                409,
                $manquants,
            );
        }

        $livraison = $donnees['mode_reception'] === 'livraison';
        $frais = $livraison ? Montant::arrondir((string) config('souk.frais_livraison_dh')) : '0.00';
        $identite = $this->authUsers->client($clientId);

        /** @var array<int, string> $reservees commandes dont le stock est réservé */
        $reservees = [];

        try {
            $commandes = DB::transaction(function () use (
                $clientId, $donnees, $livraison, $frais, $identite, $groupes, $panier, &$reservees,
            ) {
                $commandes = [];

                foreach ($groupes as $marchandId => $groupe) {
                    $commande = CommandeClient::create([
                        'client_id' => $clientId,
                        'client_nom' => $identite['nom'] ?? null,
                        'client_prenom' => $identite['prenom'] ?? null,
                        'marchand_id' => (string) $marchandId,
                        'marche_id' => $groupe['marche_id'],
                        'mode_reception' => $donnees['mode_reception'],
                        'telephone_contact' => trim($donnees['telephone_contact']),
                        'adresse_livraison' => $livraison ? trim((string) $donnees['adresse_livraison']) : null,
                        'ville' => $livraison ? trim((string) $donnees['ville']) : ($donnees['ville'] ?? null),
                        'destination_latitude' => $livraison ? round((float) $donnees['destination_latitude'], 6) : null,
                        'destination_longitude' => $livraison ? round((float) $donnees['destination_longitude'], 6) : null,
                        'note' => $donnees['note'] ?? null,
                        'date_souhaitee' => $donnees['date_souhaitee'] ?? null,
                        'statut' => 'en_attente',
                        'statut_paiement' => 'non_paye',
                        'frais_livraison' => $frais,
                        'montant_total' => bcadd($groupe['sous_total'], $frais, 2),
                        'decision_stock' => 'non_applicable',
                    ]);
                    $commandeId = (string) $commande->id;

                    // Réservation synchrone : 409 stock_insuffisant annule tout.
                    $this->stock->reserver($commandeId, (string) $marchandId, array_map(
                        fn (array $ligne) => ['stock_id' => $ligne['stock_id'], 'quantite_kg' => $ligne['quantite_kg']],
                        $groupe['lignes'],
                    ));
                    $reservees[] = $commandeId;

                    foreach ($groupe['lignes'] as $ligne) {
                        $commande->lignes()->create($ligne);
                    }

                    $this->historiser($commande, 'en_attente', $clientId, 'client', null);
                    $commandes[] = $commande;
                }

                // Le panier est vidé dans la même transaction que la création.
                $panier->lignes()->delete();
                $panier->update(['marchand_id' => null]);

                return $commandes;
            });
        } catch (Throwable $exception) {
            foreach ($reservees as $commandeId) {
                $this->libererSansEchouer($commandeId);
            }

            throw $exception;
        }

        Metriques::incrementer('orders_created_total', [], (float) count($commandes));

        return array_map(fn (CommandeClient $commande) => $this->charger($commande), $commandes);
    }

    public function accepter(CommandeClient $commande, string $acteurId): CommandeClient
    {
        return $this->transitionner($commande, 'accepter', $acteurId, 'marchand');
    }

    public function refuser(CommandeClient $commande, string $acteurId, string $motif): CommandeClient
    {
        return $this->transitionner($commande, 'refuser', $acteurId, 'marchand', $motif);
    }

    public function annulerParClient(CommandeClient $commande, string $acteurId): CommandeClient
    {
        return $this->transitionner($commande, 'annuler_client', $acteurId, 'client');
    }

    public function annulerParMarchand(CommandeClient $commande, string $acteurId, string $motif): CommandeClient
    {
        if (in_array($commande->statut, ['en_livraison', 'livree'], true)) {
            throw new ConflitMetier(
                'La commande est déjà entre les mains du livreur : elle ne peut plus être annulée.',
                'transition_invalide',
                409,
            );
        }

        return $this->transitionner($commande, 'annuler_marchand', $acteurId, 'marchand', $motif);
    }

    public function preparer(CommandeClient $commande, string $acteurId): CommandeClient
    {
        return $this->transitionner($commande, 'preparer', $acteurId, 'marchand');
    }

    /**
     * « Prête » : pour une livraison, lit le marché (point de départ) AVANT la
     * transaction ; un marché sans coordonnées bloque la recherche de livreur.
     */
    public function prete(CommandeClient $commande, string $acteurId): CommandeClient
    {
        $marche = null;

        if (self::cible($commande, 'prete') === 'prete_a_livrer') {
            $marche = $commande->marche_id !== null ? $this->marches->marche((string) $commande->marche_id) : null;

            if ($marche === null || ($marche['latitude'] ?? null) === null || ($marche['longitude'] ?? null) === null) {
                throw new ConflitMetier(
                    'Le marché n’a pas de coordonnées GPS : la recherche d’un livreur est impossible. Contactez l’administrateur.',
                    'marche_sans_coordonnees',
                    409,
                );
            }
        }

        return $this->transitionner($commande, 'prete', $acteurId, 'marchand', null, ['marche' => $marche]);
    }

    /**
     * livraison.demarree (consommateur RabbitMQ) : le livreur a récupéré la
     * commande au marché, elle part vers le client.
     */
    public function livraisonDemarree(CommandeClient $commande): CommandeClient
    {
        return $this->transitionner($commande, 'livraison_demarree', null, 'systeme', null, ['etape' => 'vers_client']);
    }

    /**
     * Copie une étape de livraison (sans changer le statut). Renvoie false si
     * le statut de la commande ne s'y prête plus (message tardif ou rejoué).
     */
    public function etapeLivraison(CommandeClient $commande, string $etape): bool
    {
        $statuts = self::ETAPES[$etape] ?? null;

        if ($statuts === null) {
            throw new \InvalidArgumentException('Étape de livraison inconnue : '.$etape);
        }

        return DB::transaction(function () use ($commande, $etape, $statuts) {
            /** @var CommandeClient $verrou */
            $verrou = CommandeClient::query()->lockForUpdate()->findOrFail($commande->id);

            if ($verrou->mode_reception !== 'livraison' || ! in_array($verrou->statut, $statuts, true)) {
                return false;
            }

            $verrou->update(['livraison_etape' => $etape]);

            return true;
        });
    }

    public function retraitEffectue(CommandeClient $commande, string $acteurId): CommandeClient
    {
        return $this->transitionner($commande, 'retrait_effectue', $acteurId, 'marchand');
    }

    /**
     * livraison.livree (consommateur RabbitMQ).
     */
    public function livree(CommandeClient $commande): CommandeClient
    {
        return $this->transitionner($commande, 'livree', null, 'systeme');
    }

    /**
     * livraison.echouee (consommateur RabbitMQ) : le stock n'est PAS remis en
     * vente, la décision revient au marchand.
     */
    public function echecLivraison(CommandeClient $commande, ?string $motif): CommandeClient
    {
        return $this->transitionner($commande, 'echec_livraison', null, 'systeme', $motif ?: 'Échec de livraison');
    }

    /**
     * Décision du marchand après un échec de livraison : définitive.
     */
    public function decisionStock(CommandeClient $commande, string $acteurId, string $decision): CommandeClient
    {
        $resultat = DB::transaction(function () use ($commande, $acteurId, $decision) {
            /** @var CommandeClient $verrou */
            $verrou = CommandeClient::query()->lockForUpdate()->findOrFail($commande->id);

            if (in_array($verrou->decision_stock, ['remis_en_stock', 'perte'], true)) {
                throw new ConflitMetier('La décision de stock a déjà été prise pour cette commande.', 'decision_deja_prise', 409);
            }

            if ($verrou->decision_stock !== 'en_attente') {
                throw new ConflitMetier(
                    'Aucune décision de stock n’est attendue pour cette commande.',
                    'decision_non_applicable',
                    409,
                );
            }

            if ($decision === 'remettre_en_stock') {
                $this->stock->liberer((string) $verrou->id);
            } else {
                $this->stock->perte((string) $verrou->id);
            }

            $verrou->update([
                'decision_stock' => $decision === 'remettre_en_stock' ? 'remis_en_stock' : 'perte',
                'decision_stock_le' => now(),
            ]);

            $this->historiser(
                $verrou,
                $verrou->statut,
                $acteurId,
                'marchand',
                $decision === 'remettre_en_stock' ? 'Décision de stock : marchandise remise en stock' : 'Décision de stock : marchandise déclarée perdue',
            );

            return $verrou;
        });

        return $this->charger($resultat);
    }

    public function charger(CommandeClient $commande): CommandeClient
    {
        return $this->enrichirNoms($commande->fresh(['lignes', 'historique']));
    }

    /**
     * Complète la commande avec le nom d'affichage du marchand et du marché
     * (attributs non persistés). Jamais bloquant : null si le service
     * propriétaire ne répond pas.
     */
    public function enrichirNoms(CommandeClient $commande): CommandeClient
    {
        $commande->setAttribute('marchand_nom', $this->authUsers->nomMarchand(
            $commande->marchand_id !== null ? (string) $commande->marchand_id : null,
        ));
        $commande->setAttribute('marche_nom', $this->marches->nomMarche(
            $commande->marche_id !== null ? (string) $commande->marche_id : null,
        ));

        return $commande;
    }

    /**
     * Cible d'une action pour une commande, ou null si elle est interdite.
     */
    public static function cible(CommandeClient $commande, string $action): ?string
    {
        $regle = self::TRANSITIONS[$action] ?? null;

        if ($regle === null || ! in_array($commande->statut, $regle['de'], true)) {
            return null;
        }

        if ($action === 'prete') {
            return $commande->mode_reception === 'livraison' ? 'prete_a_livrer' : 'prete_a_recuperer';
        }

        return $regle['vers'];
    }

    /**
     * @param  array{marche?: array<string, mixed>|null, etape?: string}  $contexte
     */
    private function transitionner(CommandeClient $commande, string $action, ?string $acteurId, string $role, ?string $motif = null, array $contexte = []): CommandeClient
    {
        $regle = self::TRANSITIONS[$action];

        if (! in_array($role, $regle['roles'], true)) {
            throw new ConflitMetier('Action réservée : '.implode(', ', $regle['roles']).'.', 'role_insuffisant', 403);
        }

        $resultat = DB::transaction(function () use ($commande, $action, $acteurId, $role, $motif, $contexte) {
            /** @var CommandeClient $verrou */
            $verrou = CommandeClient::query()->with('lignes')->lockForUpdate()->findOrFail($commande->id);
            $cible = self::cible($verrou, $action);

            if ($cible === null) {
                throw new ConflitMetier(
                    'Transition impossible depuis le statut « '.$verrou->statut.' ».',
                    'transition_invalide',
                    409,
                );
            }

            $precedent = $verrou->statut;
            $attributs = ['statut' => $cible];

            if ($motif !== null) {
                $attributs['motif'] = $motif;
            }

            if (in_array($cible, ['retiree', 'livree'], true)) {
                // Paiement à la remise de la marchandise.
                $attributs['statut_paiement'] = 'paye';
            }

            if ($action === 'echec_livraison') {
                $attributs['decision_stock'] = 'en_attente';
            }

            if ($cible === 'prete_a_livrer') {
                $attributs['livraison_etape'] = 'recherche';
            }

            if (isset($contexte['etape'])) {
                $attributs['livraison_etape'] = $contexte['etape'];
            }

            $verrou->update($attributs);
            $this->historiser($verrou, $cible, $acteurId, $role, $motif);

            if (in_array($action, self::LIBERENT_LE_STOCK, true)) {
                $this->stock->liberer((string) $verrou->id);
            }

            match (true) {
                $cible === 'prete_a_livrer' => $this->evenements->preteALivrer($verrou, (array) ($contexte['marche'] ?? [])),
                in_array($cible, ['retiree', 'livree'], true) => $this->evenements->terminee($verrou),
                $action === 'echec_livraison' => $this->evenements->echouee($verrou),
                $cible === 'annulee' => $this->evenements->annulee($verrou, $precedent),
                default => null,
            };

            return $verrou;
        });

        return $this->charger($resultat);
    }

    private function historiser(CommandeClient $commande, string $statut, ?string $acteurId, string $role, ?string $motif): void
    {
        HistoriqueCommandeClient::create([
            'commande_client_id' => (string) $commande->id,
            'statut' => $statut,
            'acteur_id' => $acteurId,
            'acteur_role' => $role,
            'motif' => $motif,
        ]);
    }

    private function libererSansEchouer(string $commandeId): void
    {
        try {
            $this->stock->liberer($commandeId);
        } catch (Throwable $exception) {
            Log::error('Libération compensatoire impossible pour la commande client '.$commandeId, [
                'erreur' => $exception->getMessage(),
            ]);
        }
    }
}
