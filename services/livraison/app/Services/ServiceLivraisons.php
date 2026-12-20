<?php

namespace App\Services;

use App\Events\EvenementLivraison;
use App\Exceptions\ConflitMetier;
use App\Messaging\Outbox;
use App\Models\DisponibiliteLivreur;
use App\Models\Livraison;
use App\Models\OffreLivraison;
use App\Support\Geo;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cycle de vie d'une mission de livraison :
 * a_affecter (recherche) -> acceptee (vers le marché, via une offre acceptée,
 * voir DispatchLivraison) -> en_cours (« Récupérée », vers le client) ->
 * livree ; echec depuis acceptee ou en_cours ; annulee si la commande est
 * annulée avant la récupération.
 *
 * Chaque transition est atomique : verrouillage de la ligne (lockForUpdate),
 * contrôle du statut et du livreur, mise à jour, trace dans l'historique ET
 * écriture de l'événement dans l'outbox, dans la même transaction. L'événement
 * ne peut donc ni se perdre (RabbitMQ arrêté) ni exister sans la transition.
 */
class ServiceLivraisons
{
    /**
     * Crée une mission en attente d'affectation (admin, service ou événement).
     *
     * @param  array<string, mixed>  $donnees
     */
    public function creer(array $donnees): Livraison
    {
        return DB::transaction(fn () => $this->creerDansTransaction($donnees));
    }

    /**
     * Variante à appeler lorsque l'appelant maîtrise déjà la transaction
     * (consommateur RabbitMQ : insertion d'idempotence + création + historique).
     * Le dispatch démarre après le commit (DispatchLivraison), ou au prochain
     * passage du ticker.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function creerDansTransaction(array $donnees): Livraison
    {
        $commandeId = $this->identifiant($donnees, 'commande_id');

        if (Livraison::query()->where('commande_id', $commandeId)->exists()) {
            throw new ConflitMetier(
                'Une livraison existe deja pour la commande '.$commandeId.'.',
                'commande_deja_livree',
                409,
            );
        }

        $livraison = Livraison::create([
            'commande_id' => $commandeId,
            'client_id' => $this->identifiant($donnees, 'client_id'),
            'client_nom' => $this->texteOptionnel($donnees['client_nom'] ?? null),
            'client_prenom' => $this->texteOptionnel($donnees['client_prenom'] ?? null),
            'marchand_id' => $this->identifiant($donnees, 'marchand_id'),
            'marche_id' => $this->identifiantOptionnel($donnees['marche_id'] ?? null, 'marche_id'),
            'marche_nom' => $this->texteOptionnel($donnees['marche_nom'] ?? null),
            'marche_ville_normalisee' => Geo::normaliserVille($this->texteOptionnel($donnees['marche_ville'] ?? null)),
            'depart_latitude' => $donnees['marche_latitude'] ?? null,
            'depart_longitude' => $donnees['marche_longitude'] ?? null,
            'livreur_id' => null,
            'mode_livraison' => (string) ($donnees['mode_livraison'] ?? 'livraison'),
            'adresse' => $this->texte($donnees, 'adresse'),
            'ville' => $this->texte($donnees, 'ville'),
            'destination_latitude' => $donnees['destination_latitude'] ?? null,
            'destination_longitude' => $donnees['destination_longitude'] ?? null,
            'telephone_client' => $this->texte($donnees, 'telephone_client'),
            'note_client' => $this->texteOptionnel($donnees['note'] ?? null),
            'date_souhaitee' => $this->dateOuNull($donnees['date_souhaitee'] ?? null),
            'date_reelle' => null,
            'montant_total' => $this->montantOuNull($donnees['montant_total'] ?? null),
            'frais_livraison' => $this->montantOuNull($donnees['frais_livraison'] ?? null),
            'lignes_json' => $this->normaliserLignes($donnees['lignes_json'] ?? $donnees['lignes'] ?? null),
            'statut' => 'a_affecter',
            'motif_echec' => null,
            'recherche_depuis_le' => now(),
        ]);

        $this->tracer(
            $livraison,
            null,
            'a_affecter',
            (string) ($donnees['commentaire_initial'] ?? 'Mission creee en attente d’affectation.'),
            $this->identifiantOptionnel($donnees['acteur_id'] ?? null, 'acteur_id'),
            (string) ($donnees['acteur_role'] ?? 'systeme'),
        );

        return $livraison->load('historique');
    }

    /**
     * « Récupérée » : le livreur assigné a pris la commande au marché ;
     * l'itinéraire bascule vers le client. Publie livraison.demarree.
     */
    public function demarrer(Livraison $livraison, string $livreurId): Livraison
    {
        return DB::transaction(function () use ($livraison, $livreurId) {
            $verrou = $this->verrouiller($livraison);

            if ($verrou->statut !== 'acceptee') {
                throw new ConflitMetier(
                    'La livraison doit etre acceptee avant de demarrer (statut : '.$verrou->statut.').',
                    'transition_invalide',
                    409,
                );
            }

            $this->verifierLivreur($verrou, $livreurId);

            $verrou->update(['statut' => 'en_cours', 'recuperee_le' => now()]);

            $this->tracer($verrou, 'acceptee', 'en_cours', 'Commande recuperee au marche par le livreur.', $livreurId, 'livreur');
            $this->publier($verrou, 'livraison.demarree');

            return $verrou->fresh(['historique']);
        });
    }

    /**
     * Clôture la mission comme livrée (client servi). Publie livraison.livree.
     */
    public function livrer(Livraison $livraison, string $livreurId): Livraison
    {
        return DB::transaction(function () use ($livraison, $livreurId) {
            $verrou = $this->verrouiller($livraison);

            if ($verrou->statut !== 'en_cours') {
                throw new ConflitMetier(
                    'La livraison doit etre en cours pour etre cloturee (statut : '.$verrou->statut.').',
                    'transition_invalide',
                    409,
                );
            }

            $this->verifierLivreur($verrou, $livreurId);
            $dateReelle = now()->toDateString();

            $verrou->update([
                'statut' => 'livree',
                'date_reelle' => $dateReelle,
                'motif_echec' => null,
            ]);

            $this->tracer($verrou, 'en_cours', 'livree', 'Livraison cloturee par le livreur.', $livreurId, 'livreur');
            $this->publier($verrou, 'livraison.livree', ['date_reelle' => $dateReelle]);

            return $verrou->fresh(['historique']);
        });
    }

    /**
     * Échec signalé par le livreur (motif libre). Publie livraison.echouee :
     * commandes demande au marchand de décider du sort de la marchandise.
     */
    public function signalerEchec(Livraison $livraison, string $livreurId, string $motif): Livraison
    {
        $motif = trim($motif);

        if ($motif === '') {
            throw new ConflitMetier(
                'Le motif de l’echec est obligatoire.',
                'motif_obligatoire',
                422,
            );
        }

        return DB::transaction(function () use ($livraison, $livreurId, $motif) {
            $verrou = $this->verrouiller($livraison);

            if (! in_array($verrou->statut, Livraison::STATUTS_ACTIFS, true)) {
                throw new ConflitMetier(
                    'Seule une livraison acceptee ou en cours peut echouer (statut : '.$verrou->statut.').',
                    'transition_invalide',
                    409,
                );
            }

            $this->verifierLivreur($verrou, $livreurId);

            return $this->echouer($verrou, $motif, $livreurId, 'Echec signale : '.$motif);
        });
    }

    /**
     * Client injoignable : possible DELAI_ATTENTE_CLIENT_MIN minutes après
     * l'arrivée du livreur (alerte des 100 m). Le stock n'est pas remis en
     * vente : le marchand décidera (livraison.echouee).
     */
    public function annulerClientAbsent(Livraison $livraison, string $livreurId): Livraison
    {
        return DB::transaction(function () use ($livraison, $livreurId) {
            $verrou = $this->verrouiller($livraison);

            if ($verrou->statut !== 'en_cours') {
                throw new ConflitMetier(
                    'Seule une livraison en cours peut etre annulee pour client injoignable (statut : '.$verrou->statut.').',
                    'transition_invalide',
                    409,
                );
            }

            $this->verifierLivreur($verrou, $livreurId);
            $possibleLe = $verrou->annulationClientAbsentPossibleLe();

            if ($possibleLe === null || now()->lt($possibleLe)) {
                throw new ConflitMetier(
                    $possibleLe === null
                        ? 'Vous devez etre arrive chez le client avant de pouvoir annuler.'
                        : 'Patientez encore : l’annulation sera possible a partir de '.$possibleLe->format('H:i').'.',
                    'delai_attente_non_ecoule',
                    409,
                );
            }

            return $this->echouer($verrou, 'client_injoignable', $livreurId, 'Client injoignable apres le delai d’attente.');
        });
    }

    /**
     * Le livreur en course arrive à moins de RAYON_PROCHE_M mètres : une seule
     * alerte (proche_notifie_le), publiée dans la transaction.
     */
    public function signalerProximite(Livraison $livraison, int $distanceM): bool
    {
        return DB::transaction(function () use ($livraison, $distanceM) {
            $verrou = $this->verrouiller($livraison);

            if ($verrou->statut !== 'en_cours' || $verrou->proche_notifie_le !== null) {
                return false;
            }

            $verrou->update(['proche_notifie_le' => now(), 'arrivee_le' => now()]);

            $this->tracer($verrou, 'en_cours', 'en_cours', 'Livreur a moins de '.config('livraison.rayon_proche_m').' m du client.', $verrou->livreur_id, 'systeme');
            $this->publier($verrou, 'livraison.proche', [
                'distance_m' => $distanceM,
                'rayon_m' => (int) config('livraison.rayon_proche_m'),
            ]);

            return true;
        });
    }

    /**
     * commande.client.annulee (consommateur, transaction de l'appelant) :
     * mission annulée tant que le livreur n'a pas récupéré la commande ; les
     * offres actives sont annulées et le livreur engagé est libéré et prévenu.
     * Une mission déjà en cours (commande récupérée) n'est pas touchée.
     *
     * @return 'traite'|'ignore'
     */
    public function annulerPourCommande(string $commandeId, ?string $motif): string
    {
        /** @var Livraison|null $verrou */
        $verrou = Livraison::query()->where('commande_id', $commandeId)->lockForUpdate()->first();

        if ($verrou === null) {
            return 'ignore';
        }

        if (! in_array($verrou->statut, ['a_affecter', 'acceptee'], true)) {
            if ($verrou->statut === 'en_cours') {
                Log::warning('Commande annulee alors que le livreur l’a deja recuperee : mission conservee.', [
                    'commande_id' => $commandeId,
                    'livraison_id' => (string) $verrou->id,
                    'livreur_id' => (string) $verrou->livreur_id,
                ]);
            }

            return 'ignore';
        }

        $ancien = $verrou->statut;
        $livreurEngage = $verrou->livreur_id;

        $offres = OffreLivraison::query()
            ->where('livraison_id', $verrou->id)
            ->where('statut', 'envoyee')
            ->lockForUpdate()
            ->get();

        foreach ($offres as $offre) {
            $offre->update(['statut' => 'annulee', 'repondue_le' => now()]);
            $this->publier($verrou, 'livraison.offre_annulee', [
                'livreur_id' => (string) $offre->livreur_id,
                'offre_id' => (string) $offre->id,
                'tour' => $offre->tour,
                'course_annulee' => false,
            ]);
        }

        $verrou->update(['statut' => 'annulee', 'motif_echec' => $motif !== null ? mb_substr($motif, 0, 255) : null]);
        $this->tracer($verrou, $ancien, 'annulee', 'Commande annulee : mission annulee.', null, 'systeme');

        if ($livreurEngage !== null) {
            // Le livreur redevient disponible pour d'autres offres.
            DisponibiliteLivreur::query()->whereKey($livreurEngage)->update(['disponible' => true]);
            $this->publier($verrou, 'livraison.offre_annulee', [
                'livreur_id' => (string) $livreurEngage,
                'offre_id' => null,
                'tour' => $verrou->tour_recherche,
                'course_annulee' => true,
            ]);
        }

        return 'traite';
    }

    /**
     * Payload commun à tous les événements livraison.*.
     *
     * @param  array<string, mixed>  $supplement
     * @return array<string, mixed>
     */
    public static function payload(Livraison $livraison, array $supplement = []): array
    {
        return array_merge([
            'livraison_id' => (string) $livraison->id,
            'commande_id' => (string) $livraison->commande_id,
            'client_id' => (string) $livraison->client_id,
            'marchand_id' => (string) $livraison->marchand_id,
            'livreur_id' => $livraison->livreur_id === null ? null : (string) $livraison->livreur_id,
            'marche_id' => $livraison->marche_id === null ? null : (string) $livraison->marche_id,
            'etape' => $livraison->etape(),
        ], $supplement);
    }

    /**
     * Écrit un événement livraison.* dans l'outbox (transaction courante).
     *
     * @param  array<string, mixed>  $supplement
     */
    public function publier(Livraison $livraison, string $type, array $supplement = []): void
    {
        Outbox::enregistrer(new EvenementLivraison($type, self::payload($livraison, $supplement)));
    }

    public function tracer(
        Livraison $livraison,
        ?string $ancienStatut,
        string $nouveauStatut,
        string $commentaire,
        ?string $acteurId,
        string $acteurRole,
    ): void {
        $livraison->historique()->create([
            'ancien_statut' => $ancienStatut,
            'nouveau_statut' => $nouveauStatut,
            'commentaire' => mb_substr($commentaire, 0, 255),
            'acteur_id' => $acteurId,
            'acteur_role' => $acteurRole,
        ]);
    }

    private function echouer(Livraison $verrou, string $motif, string $livreurId, string $commentaire): Livraison
    {
        $ancienStatut = $verrou->statut;

        $verrou->update([
            'statut' => 'echec',
            'motif_echec' => mb_substr($motif, 0, 255),
        ]);

        $this->tracer($verrou, $ancienStatut, 'echec', $commentaire, $livreurId, 'livreur');
        $this->publier($verrou, 'livraison.echouee', [
            'motif' => mb_substr($motif, 0, 255),
            'decision_stock_requise' => true,
        ]);

        return $verrou->fresh(['historique']);
    }

    private function verrouiller(Livraison $livraison): Livraison
    {
        /** @var Livraison $verrou */
        $verrou = Livraison::query()->lockForUpdate()->findOrFail($livraison->id);

        return $verrou;
    }

    private function verifierLivreur(Livraison $livraison, string $livreurId): void
    {
        if ((string) $livraison->livreur_id !== $livreurId) {
            throw new ConflitMetier(
                'Cette livraison ne vous est pas assignee.',
                'livreur_non_assigne',
                409,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function identifiant(array $donnees, string $champ): string
    {
        $valeur = $donnees[$champ] ?? null;

        if (is_int($valeur) || is_string($valeur)) {
            $texte = trim((string) $valeur);

            if ($texte !== '' && preg_match('/^\d+$/', $texte) === 1 && ltrim($texte, '0') !== '') {
                return $texte;
            }
        }

        throw new ConflitMetier(
            'Identifiant invalide pour '.$champ.'.',
            'donnees_invalides',
            422,
        );
    }

    private function identifiantOptionnel(mixed $valeur, string $champ): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        return $this->identifiant([$champ => $valeur], $champ);
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function texte(array $donnees, string $champ): string
    {
        $valeur = $donnees[$champ] ?? null;

        if (! is_string($valeur) || trim($valeur) === '') {
            throw new ConflitMetier(
                'Le champ '.$champ.' est obligatoire.',
                'donnees_invalides',
                422,
            );
        }

        return trim($valeur);
    }

    private function texteOptionnel(mixed $valeur): ?string
    {
        if (! is_string($valeur)) {
            return null;
        }

        $texte = trim($valeur);

        return $texte === '' ? null : $texte;
    }

    private function dateOuNull(mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (! is_string($valeur) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) !== 1) {
            throw new ConflitMetier(
                'La date souhaitee doit etre au format AAAA-MM-JJ.',
                'donnees_invalides',
                422,
            );
        }

        [$annee, $mois, $jour] = array_map('intval', explode('-', $valeur));

        if (! checkdate($mois, $jour, $annee)) {
            throw new ConflitMetier(
                'La date souhaitee est invalide.',
                'donnees_invalides',
                422,
            );
        }

        return $valeur;
    }

    private function montantOuNull(mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (! is_numeric($valeur)) {
            throw new ConflitMetier(
                'Le montant total doit etre numerique.',
                'donnees_invalides',
                422,
            );
        }

        $montant = Montant::arrondir((string) $valeur);

        if (bccomp($montant, '0', 2) < 0) {
            throw new ConflitMetier(
                'Le montant total ne peut pas etre negatif.',
                'donnees_invalides',
                422,
            );
        }

        return $montant;
    }

    private function normaliserLignes(mixed $lignes): ?array
    {
        if ($lignes === null) {
            return null;
        }

        if (! is_array($lignes)) {
            throw new ConflitMetier(
                'Les lignes de la commande doivent etre un tableau.',
                'donnees_invalides',
                422,
            );
        }

        $resultat = [];

        foreach ($lignes as $ligne) {
            if (! is_array($ligne)) {
                throw new ConflitMetier(
                    'Ligne de commande invalide.',
                    'donnees_invalides',
                    422,
                );
            }

            $normalisee = $ligne;

            if (isset($ligne['produit_id'])) {
                $normalisee['produit_id'] = (string) $ligne['produit_id'];
            }

            if (isset($ligne['produit_nom'])) {
                $normalisee['produit_nom'] = (string) $ligne['produit_nom'];
            }

            if (isset($ligne['quantite_kg']) && is_numeric($ligne['quantite_kg'])) {
                $normalisee['quantite_kg'] = Montant::quantite((string) $ligne['quantite_kg']);
            }

            if (isset($ligne['prix_kg']) && is_numeric($ligne['prix_kg'])) {
                $normalisee['prix_kg'] = Montant::arrondir((string) $ligne['prix_kg']);
            }

            $resultat[] = $normalisee;
        }

        return $resultat;
    }
}
