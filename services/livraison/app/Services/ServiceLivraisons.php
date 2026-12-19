<?php

namespace App\Services;

use App\Events\LivraisonEchouee;
use App\Events\LivraisonLivree;
use App\Exceptions\ConflitMetier;
use App\Models\Livraison;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cycle de vie d'une mission de livraison :
 * a_affecter -> acceptee -> en_cours -> livree, ou echec depuis en_cours.
 *
 * Chaque transition est atomique : verrouillage de la ligne (lockForUpdate),
 * controle du statut et du livreur, mise a jour et trace dans l'historique
 * dans la meme transaction. Les evenements RabbitMQ sont publies apres le
 * commit ; un echec du broker est journalise sans annuler la transition.
 */
class ServiceLivraisons
{
    /**
     * Cree une mission en attente d'affectation (admin, service ou evenement).
     *
     * @param  array<string, mixed>  $donnees
     */
    public function creer(array $donnees): Livraison
    {
        return DB::transaction(fn () => $this->creerDansTransaction($donnees));
    }

    /**
     * Variante a appeler lorsque l'appelant maitrise deja la transaction
     * (consommateur RabbitMQ : insertion d'idempotence + creation + historique).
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
            'livreur_id' => null,
            'mode_livraison' => (string) ($donnees['mode_livraison'] ?? 'livraison'),
            'adresse' => $this->texte($donnees, 'adresse'),
            'ville' => $this->texte($donnees, 'ville'),
            'telephone_client' => $this->texte($donnees, 'telephone_client'),
            'date_souhaitee' => $this->dateOuNull($donnees['date_souhaitee'] ?? null),
            'date_reelle' => null,
            'montant_total' => $this->montantOuNull($donnees['montant_total'] ?? null),
            'lignes_json' => $this->normaliserLignes($donnees['lignes_json'] ?? $donnees['lignes'] ?? null),
            'statut' => 'a_affecter',
            'motif_echec' => null,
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
     * Un livreur accepte une mission disponible.
     */
    public function accepter(Livraison $livraison, string $livreurId): Livraison
    {
        return DB::transaction(function () use ($livraison, $livreurId) {
            /** @var Livraison $verrou */
            $verrou = Livraison::query()->lockForUpdate()->findOrFail($livraison->id);

            if ($verrou->statut !== 'a_affecter' || $verrou->livreur_id !== null) {
                throw new ConflitMetier(
                    'Cette livraison n’est plus disponible (statut : '.$verrou->statut.').',
                    'transition_invalide',
                    409,
                );
            }

            $verrou->update([
                'statut' => 'acceptee',
                'livreur_id' => $livreurId,
            ]);

            $this->tracer(
                $verrou,
                'a_affecter',
                'acceptee',
                'Mission acceptee par le livreur.',
                $livreurId,
                'livreur',
            );

            return $verrou->fresh(['historique']);
        });
    }

    /**
     * Le livreur assigne demarre la tournee.
     */
    public function demarrer(Livraison $livraison, string $livreurId): Livraison
    {
        return DB::transaction(function () use ($livraison, $livreurId) {
            /** @var Livraison $verrou */
            $verrou = Livraison::query()->lockForUpdate()->findOrFail($livraison->id);

            if ($verrou->statut !== 'acceptee') {
                throw new ConflitMetier(
                    'La livraison doit etre acceptee avant de demarrer (statut : '.$verrou->statut.').',
                    'transition_invalide',
                    409,
                );
            }

            $this->verifierLivreur($verrou, $livreurId);

            $verrou->update(['statut' => 'en_cours']);

            $this->tracer(
                $verrou,
                'acceptee',
                'en_cours',
                'Livraison demarree par le livreur.',
                $livreurId,
                'livreur',
            );

            return $verrou->fresh(['historique']);
        });
    }

    /**
     * Cloture la mission comme livree et publie livraison.livree apres commit.
     */
    public function livrer(Livraison $livraison, string $livreurId): Livraison
    {
        $dateReelle = now()->toDateString();

        $livree = DB::transaction(function () use ($livraison, $livreurId, $dateReelle) {
            /** @var Livraison $verrou */
            $verrou = Livraison::query()->lockForUpdate()->findOrFail($livraison->id);

            if ($verrou->statut !== 'en_cours') {
                throw new ConflitMetier(
                    'La livraison doit etre en cours pour etre cloturee (statut : '.$verrou->statut.').',
                    'transition_invalide',
                    409,
                );
            }

            $this->verifierLivreur($verrou, $livreurId);

            $verrou->update([
                'statut' => 'livree',
                'date_reelle' => $dateReelle,
                'motif_echec' => null,
            ]);

            $this->tracer(
                $verrou,
                'en_cours',
                'livree',
                'Livraison cloturee par le livreur.',
                $livreurId,
                'livreur',
            );

            return $verrou->fresh(['historique']);
        });

        $this->publierSurRabbitMq(function () use ($livree, $livreurId, $dateReelle): void {
            event(new LivraisonLivree(
                (string) $livree->id,
                (string) $livree->commande_id,
                $livreurId,
                $dateReelle,
            ));
        });

        return $livree;
    }

    /**
     * Signale l'echec de la mission et publie livraison.echouee apres commit.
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

        $enEchec = DB::transaction(function () use ($livraison, $livreurId, $motif) {
            /** @var Livraison $verrou */
            $verrou = Livraison::query()->lockForUpdate()->findOrFail($livraison->id);

            if (! in_array($verrou->statut, ['acceptee', 'en_cours'], true)) {
                throw new ConflitMetier(
                    'Seule une livraison acceptee ou en cours peut echouer (statut : '.$verrou->statut.').',
                    'transition_invalide',
                    409,
                );
            }

            $this->verifierLivreur($verrou, $livreurId);
            $ancienStatut = $verrou->statut;

            $verrou->update([
                'statut' => 'echec',
                'motif_echec' => $motif,
            ]);

            $this->tracer(
                $verrou,
                $ancienStatut,
                'echec',
                'Echec signale : '.$motif,
                $livreurId,
                'livreur',
            );

            return $verrou->fresh(['historique']);
        });

        $this->publierSurRabbitMq(function () use ($enEchec, $livreurId, $motif): void {
            event(new LivraisonEchouee(
                (string) $enEchec->id,
                (string) $enEchec->commande_id,
                $livreurId,
                $motif,
            ));
        });

        return $enEchec;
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

    private function tracer(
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
            'commentaire' => $commentaire,
            'acteur_id' => $acteurId,
            'acteur_role' => $acteurRole,
        ]);
    }

    /**
     * Un echec de publication RabbitMQ ne doit jamais annuler l'ecriture
     * metier deja validee : on journalise l'incident et on poursuit.
     */
    private function publierSurRabbitMq(callable $publication): void
    {
        try {
            $publication();
        } catch (Throwable $exception) {
            Log::error('Publication RabbitMQ impossible pour une livraison : '.$exception->getMessage(), [
                'exception' => $exception,
            ]);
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
