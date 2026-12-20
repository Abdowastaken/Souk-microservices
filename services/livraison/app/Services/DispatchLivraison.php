<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\DisponibiliteLivreur;
use App\Models\Livraison;
use App\Models\OffreLivraison;
use App\Support\Geo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dispatch d'une mission : les livreurs sont sollicités UN PAR UN, du plus
 * proche du marché au plus loin (ST_Distance_Sphere).
 *
 * Candidat : disponible, validé (auth-users, cache 60 s), rattaché à un marché
 * de la MÊME ville que celui de la mission, position récente
 * (POSITION_PEREMPTION_S), sans course active, sans autre offre en attente,
 * et n'ayant pas encore reçu d'offre pour cette mission DANS LE TOUR EN COURS.
 *
 * Tours de recherche : une mission commence au tour 1 ; chaque relance du
 * marchand ouvre le tour suivant (livraisons.tour_recherche). Les offres des
 * tours précédents ne comptent plus : un livreur qui a refusé ou laissé
 * expirer peut être sollicité de nouveau. MAX_OFFRES se compte par tour, et
 * seule une offre du tour en cours peut être acceptée ou refusée.
 *
 * Une offre expire après DELAI_OFFRE_S ; un refus ou une expiration envoie
 * l'offre suivante. Après MAX_OFFRES offres dans un tour de recherche, la
 * mission passe « sans livreur » (livraison.sans_livreur) et le marchand peut
 * relancer. Sans aucun candidat, elle reste en recherche (statut a_affecter,
 * sans_livreur_le null) pendant DELAI_RECHERCHE_S secondes à compter de
 * recherche_depuis_le ; le ticker réessaie à chaque passage puis la marque
 * « sans livreur » une fois le délai écoulé. Une relance repart de
 * recherche_depuis_le = maintenant.
 *
 * Ordre des verrous, partout : livraison puis offres puis disponibilité.
 */
class DispatchLivraison
{
    public function __construct(
        private readonly ServiceLivraisons $livraisons,
        private readonly ClientsInternes $internes,
    ) {}

    /**
     * Envoie l'offre suivante d'une mission (transaction propre).
     */
    public function envoyerOffreSuivante(string $livraisonId): ?OffreLivraison
    {
        return DB::transaction(function () use ($livraisonId) {
            /** @var Livraison|null $verrou */
            $verrou = Livraison::query()->lockForUpdate()->find($livraisonId);

            return $verrou === null ? null : $this->envoyerSuivanteVerrouillee($verrou);
        });
    }

    /**
     * Dispatch déclenché juste après la création d'une mission. Un échec
     * (service amont indisponible) est journalisé : le ticker reprendra.
     */
    public function demarrerSansEchouer(string $livraisonId): void
    {
        try {
            $this->envoyerOffreSuivante($livraisonId);
        } catch (Throwable $exception) {
            Log::warning('Dispatch differe au prochain passage du ticker.', [
                'livraison_id' => $livraisonId,
                'erreur' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * À appeler avec la mission verrouillée (lockForUpdate) dans la transaction.
     */
    public function envoyerSuivanteVerrouillee(Livraison $livraison, bool $marquerSiAucun = true): ?OffreLivraison
    {
        if ($livraison->statut !== 'a_affecter' || $livraison->livreur_id !== null || $livraison->sans_livreur_le !== null) {
            return null;
        }

        $offreActive = OffreLivraison::query()
            ->where('livraison_id', $livraison->id)
            ->where('tour', $livraison->tour_recherche)
            ->where('statut', 'envoyee')
            ->exists();

        if ($offreActive) {
            return null;
        }

        if (! $this->completerDepart($livraison)) {
            $this->marquerSansLivreur($livraison, 'marche_sans_coordonnees');

            return null;
        }

        $offresDuTour = OffreLivraison::query()
            ->where('livraison_id', $livraison->id)
            ->where('tour', $livraison->tour_recherche)
            ->count();

        if ($offresDuTour >= (int) config('livraison.max_offres')) {
            $this->marquerSansLivreur($livraison, 'offres_epuisees');

            return null;
        }

        foreach ($this->candidats($livraison) as $candidat) {
            $offre = $this->solliciter($livraison, (string) $candidat->livreur_id, (int) round((float) $candidat->distance_m));

            if ($offre !== null) {
                return $offre;
            }
        }

        // Sans candidat : attendre la fin de la fenêtre de recherche avant de
        // marquer « sans livreur » (le ticker réessaie à chaque passage) ; si
        // la fenêtre est désactivée (0) ou écoulée, marquer immédiatement.
        if ($marquerSiAucun && ! $this->dansLaFenetreDeRecherche($livraison)) {
            $this->marquerSansLivreur($livraison, 'aucun_livreur_disponible');
        }

        return null;
    }

    private function dansLaFenetreDeRecherche(Livraison $livraison): bool
    {
        $delai = (int) config('livraison.delai_recherche_s');

        if ($delai <= 0) {
            return false;
        }

        $depuis = $livraison->recherche_depuis_le ?? $livraison->created_at ?? now();

        return now()->lt($depuis->copy()->addSeconds($delai));
    }

    /**
     * Ticker : expire les offres échues et sollicite le livreur suivant.
     */
    public function expirerOffres(int $lot = 100): int
    {
        $livraisonIds = OffreLivraison::query()
            ->join('livraisons', 'livraisons.id', '=', 'offres_livraison.livraison_id')
            ->whereColumn('offres_livraison.tour', 'livraisons.tour_recherche')
            ->where('offres_livraison.statut', 'envoyee')
            ->where('offres_livraison.expire_le', '<=', now())
            ->orderBy('offres_livraison.expire_le')
            ->limit($lot)
            ->pluck('offres_livraison.livraison_id')
            ->unique();

        $expirees = 0;

        foreach ($livraisonIds as $livraisonId) {
            $expirees += DB::transaction(function () use ($livraisonId) {
                /** @var Livraison $verrou */
                $verrou = Livraison::query()->lockForUpdate()->findOrFail($livraisonId);

                $offres = OffreLivraison::query()
                    ->where('livraison_id', $verrou->id)
                    ->where('tour', $verrou->tour_recherche)
                    ->where('statut', 'envoyee')
                    ->where('expire_le', '<=', now())
                    ->lockForUpdate()
                    ->get();

                foreach ($offres as $offre) {
                    $offre->update(['statut' => 'expiree']);
                    $this->livraisons->publier($verrou, 'livraison.offre_expiree', [
                        'livreur_id' => (string) $offre->livreur_id,
                        'offre_id' => (string) $offre->id,
                        'tour' => $offre->tour,
                    ]);
                }

                $this->envoyerSuivanteVerrouillee($verrou);

                return $offres->count();
            });
        }

        return $expirees;
    }

    /**
     * Ticker : missions en recherche sans offre en attente (création dont le
     * dispatch a échoué, livreur devenu indisponible...).
     */
    public function dispatcherEnAttente(int $lot = 50): int
    {
        $ids = Livraison::query()
            ->where('statut', 'a_affecter')
            ->whereNull('livreur_id')
            ->whereNull('sans_livreur_le')
            ->whereNotExists(function ($requete) {
                $requete->selectRaw('1')
                    ->from('offres_livraison')
                    ->whereColumn('offres_livraison.livraison_id', 'livraisons.id')
                    ->whereColumn('offres_livraison.tour', 'livraisons.tour_recherche')
                    ->where('offres_livraison.statut', 'envoyee');
            })
            ->orderBy('id')
            ->limit($lot)
            ->pluck('id');

        $envoyees = 0;

        foreach ($ids as $id) {
            try {
                $envoyees += $this->envoyerOffreSuivante((string) $id) !== null ? 1 : 0;
            } catch (Throwable $exception) {
                Log::warning('Dispatch impossible pour cette mission, nouvel essai au prochain passage.', [
                    'livraison_id' => (string) $id,
                    'erreur' => $exception->getMessage(),
                ]);
            }
        }

        return $envoyees;
    }

    /**
     * Offre en attente de réponse pour ce livreur (restauration du popup).
     */
    public function offreEnCours(string $livreurId): ?OffreLivraison
    {
        return OffreLivraison::query()
            ->with('livraison')
            ->where('livreur_id', $livreurId)
            ->where('statut', 'envoyee')
            ->where('expire_le', '>', now())
            ->whereHas('livraison', fn ($requete) => $requete->whereColumn('livraisons.tour_recherche', 'offres_livraison.tour'))
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Acceptation atomique : l'offre doit être encore envoyée et non expirée,
     * la mission encore sans livreur. Sinon 409 offre_expiree ; un seul
     * livreur peut gagner.
     *
     * @param  array<string, mixed>  $livreur  fiche interne (auth-users)
     */
    public function accepter(string $offreId, string $livreurId, array $livreur): Livraison
    {
        $offre = $this->offreDuLivreur($offreId, $livreurId);

        return DB::transaction(function () use ($offre, $livreurId, $livreur) {
            /** @var Livraison $verrou */
            $verrou = Livraison::query()->lockForUpdate()->findOrFail($offre->livraison_id);
            $maintenant = now();

            // Une offre d'un tour précédent n'est jamais acceptable.
            $offreAcceptee = DB::table('offres_livraison')
                ->where('id', $offre->id)
                ->where('tour', $verrou->tour_recherche)
                ->where('statut', 'envoyee')
                ->where('expire_le', '>', $maintenant)
                ->update(['statut' => 'acceptee', 'repondue_le' => $maintenant]);

            if ($offreAcceptee === 0) {
                throw $this->offreExpiree();
            }

            $missionAttribuee = DB::table('livraisons')
                ->where('id', $verrou->id)
                ->whereNull('livreur_id')
                ->where('statut', 'a_affecter')
                ->update([
                    'livreur_id' => $livreurId,
                    'statut' => 'acceptee',
                    'livreur_prenom' => isset($livreur['prenom']) ? mb_substr((string) $livreur['prenom'], 0, 100) : null,
                    'livreur_telephone' => isset($livreur['telephone']) ? mb_substr((string) $livreur['telephone'], 0, 20) : null,
                    'updated_at' => $maintenant,
                ]);

            if ($missionAttribuee === 0) {
                throw $this->offreExpiree();
            }

            // Le livreur n'est plus sollicité tant qu'il est en course.
            DisponibiliteLivreur::query()->whereKey($livreurId)->update(['disponible' => false]);

            $verrou->refresh();
            $this->livraisons->tracer($verrou, 'a_affecter', 'acceptee', 'Offre acceptee par le livreur.', $livreurId, 'livreur');
            $this->livraisons->publier($verrou, 'livraison.acceptee', [
                'offre_id' => (string) $offre->id,
                'livreur_prenom' => $verrou->livreur_prenom,
            ]);

            return $verrou->fresh(['historique']);
        });
    }

    /**
     * Refus : l'offre suivante part immédiatement.
     */
    public function refuser(string $offreId, string $livreurId): void
    {
        $offre = $this->offreDuLivreur($offreId, $livreurId);

        DB::transaction(function () use ($offre) {
            /** @var Livraison $verrou */
            $verrou = Livraison::query()->lockForUpdate()->findOrFail($offre->livraison_id);

            $refusee = DB::table('offres_livraison')
                ->where('id', $offre->id)
                ->where('tour', $verrou->tour_recherche)
                ->where('statut', 'envoyee')
                ->where('expire_le', '>', now())
                ->update(['statut' => 'refusee', 'repondue_le' => now()]);

            if ($refusee === 0) {
                throw $this->offreExpiree();
            }

            $this->envoyerSuivanteVerrouillee($verrou);
        });
    }

    /**
     * Le livreur se rend indisponible : ses offres en attente sont refusées
     * et chaque mission concernée passe au livreur suivant.
     */
    public function retirerOffresDuLivreur(string $livreurId): void
    {
        $livraisonIds = OffreLivraison::query()
            ->where('livreur_id', $livreurId)
            ->where('statut', 'envoyee')
            ->pluck('livraison_id');

        foreach ($livraisonIds as $livraisonId) {
            DB::transaction(function () use ($livraisonId, $livreurId) {
                /** @var Livraison $verrou */
                $verrou = Livraison::query()->lockForUpdate()->findOrFail($livraisonId);

                DB::table('offres_livraison')
                    ->where('livraison_id', $verrou->id)
                    ->where('tour', $verrou->tour_recherche)
                    ->where('livreur_id', $livreurId)
                    ->where('statut', 'envoyee')
                    ->update(['statut' => 'refusee', 'repondue_le' => now()]);

                $this->envoyerSuivanteVerrouillee($verrou);
            });
        }
    }

    /**
     * Relance par le marchand d'une mission restée sans livreur : ouvre le tour
     * de recherche suivant (MAX_OFFRES de nouveau), où tous les livreurs
     * éligibles peuvent être sollicités, y compris ceux des tours précédents.
     *
     * Sûre en concurrence : la mission est verrouillée (SELECT ... FOR UPDATE)
     * et n'est plus « sans livreur » après la relance, même sans candidat
     * immédiat (le ticker la marquera au passage suivant) : un second clic
     * simultané reçoit 409 relance_impossible.
     */
    public function relancer(string $commandeId, string $marchandId): Livraison
    {
        return DB::transaction(function () use ($commandeId, $marchandId) {
            /** @var Livraison $verrou */
            $verrou = Livraison::query()->where('commande_id', $commandeId)->lockForUpdate()->firstOrFail();

            if ((string) $verrou->marchand_id !== $marchandId) {
                throw new ConflitMetier('Vous n’avez pas acces a cette livraison.', 'acces_refuse', 403);
            }

            if ($verrou->statut !== 'a_affecter' || $verrou->sans_livreur_le === null) {
                throw new ConflitMetier(
                    'La recherche d’un livreur ne peut etre relancee que pour une mission restee sans livreur.',
                    'relance_impossible',
                    409,
                );
            }

            // Une offre restée « envoyée » d'un tour précédent ne doit plus
            // pouvoir être acceptée : elle est close sans notification.
            DB::table('offres_livraison')
                ->where('livraison_id', $verrou->id)
                ->where('statut', 'envoyee')
                ->update(['statut' => 'expiree']);

            $tour = $verrou->tour_recherche + 1;
            $verrou->update(['sans_livreur_le' => null, 'recherche_depuis_le' => now(), 'tour_recherche' => $tour]);

            $this->livraisons->tracer($verrou, 'a_affecter', 'a_affecter', 'Recherche d’un livreur relancee par le marchand (tour '.$tour.').', $marchandId, 'marchand');
            $this->livraisons->publier($verrou, 'livraison.recherche_relancee', ['tour' => $tour]);

            $this->envoyerSuivanteVerrouillee($verrou, marquerSiAucun: false);

            return $verrou->fresh(['historique']);
        });
    }

    /**
     * Candidats triés du plus proche au plus loin du marché.
     *
     * @return array<int, object{livreur_id: int|string, distance_m: float|string}>
     */
    private function candidats(Livraison $livraison): array
    {
        $seuil = now()->subSeconds((int) config('livraison.position_peremption_s'));

        return DB::select(
            'SELECT d.livreur_id,
                    ST_Distance_Sphere(POINT(d.longitude, d.latitude), POINT(?, ?)) AS distance_m
               FROM livreurs_disponibilite d
              WHERE d.disponible = 1
                AND d.ville_normalisee = ?
                AND d.latitude IS NOT NULL
                AND d.position_maj_le >= ?
                AND NOT EXISTS (SELECT 1 FROM livraisons l
                                 WHERE l.livreur_id = d.livreur_id AND l.statut IN (\'acceptee\', \'en_cours\'))
                AND NOT EXISTS (SELECT 1 FROM offres_livraison o
                                 WHERE o.livreur_id = d.livreur_id AND o.statut = \'envoyee\')
                AND NOT EXISTS (SELECT 1 FROM offres_livraison o
                                 WHERE o.livraison_id = ? AND o.tour = ? AND o.livreur_id = d.livreur_id)
              ORDER BY distance_m ASC, d.livreur_id ASC
              LIMIT 10',
            [
                $livraison->depart_longitude,
                $livraison->depart_latitude,
                $livraison->marche_ville_normalisee,
                $seuil,
                $livraison->id,
                $livraison->tour_recherche,
            ],
        );
    }

    /**
     * Revérifie le candidat sous verrou (une autre mission a pu le solliciter
     * entre-temps) et sa validation, puis crée l'offre.
     */
    private function solliciter(Livraison $livraison, string $livreurId, int $distanceM): ?OffreLivraison
    {
        /** @var DisponibiliteLivreur|null $dispo */
        $dispo = DisponibiliteLivreur::query()->lockForUpdate()->find($livreurId);

        if ($dispo === null || ! $dispo->disponible || ! $dispo->positionRecente()) {
            return null;
        }

        $occupe = OffreLivraison::query()->where('livreur_id', $livreurId)->where('statut', 'envoyee')->exists()
            || Livraison::query()->where('livreur_id', $livreurId)->whereIn('statut', Livraison::STATUTS_ACTIFS)->exists();

        if ($occupe) {
            return null;
        }

        $fiche = $this->internes->livreur($livreurId);

        if ($fiche === null || ($fiche['statut_validation'] ?? null) !== 'valide' || ($fiche['statut'] ?? 'actif') !== 'actif') {
            // Validation retirée ou compte suspendu depuis : plus sollicité.
            $dispo->update(['disponible' => false]);

            return null;
        }

        $rang = (int) OffreLivraison::query()->where('livraison_id', $livraison->id)->max('rang') + 1;
        $maintenant = now();
        $delai = (int) config('livraison.delai_offre_s');

        $offre = OffreLivraison::create([
            'livraison_id' => $livraison->id,
            'livreur_id' => $livreurId,
            'tour' => $livraison->tour_recherche,
            'rang' => $rang,
            'distance_m' => $distanceM,
            'statut' => 'envoyee',
            'envoyee_le' => $maintenant,
            'expire_le' => $maintenant->copy()->addSeconds($delai),
        ]);

        // Aucune donnée du client dans l'offre : distances, marché et frais seulement.
        $this->livraisons->publier($livraison, 'livraison.offre_envoyee', [
            'livreur_id' => $livreurId,
            'offre_id' => (string) $offre->id,
            'tour' => $livraison->tour_recherche,
            'rang' => $rang,
            'expire_le' => $offre->expire_le->toIso8601String(),
            'delai_s' => $delai,
            'marche_nom' => $livraison->marche_nom,
            'distance_livreur_marche_m' => $distanceM,
            'distance_marche_client_m' => self::distanceMarcheClient($livraison),
            'frais_livraison' => $livraison->frais_livraison === null ? null : (string) $livraison->frais_livraison,
        ]);

        return $offre;
    }

    public static function distanceMarcheClient(Livraison $livraison): ?int
    {
        if ($livraison->depart_latitude === null || $livraison->destination_latitude === null) {
            return null;
        }

        return (int) round(Geo::distanceM(
            (float) $livraison->depart_latitude,
            (float) $livraison->depart_longitude,
            (float) $livraison->destination_latitude,
            (float) $livraison->destination_longitude,
        ));
    }

    /**
     * Mission créée avec l'ancien format d'événement (sans point de départ) :
     * lit la fiche interne du marché.
     */
    private function completerDepart(Livraison $livraison): bool
    {
        if ($livraison->depart_latitude !== null && $livraison->marche_ville_normalisee !== null) {
            return true;
        }

        if ($livraison->marche_id === null) {
            return false;
        }

        $marche = $this->internes->marche((string) $livraison->marche_id);

        if ($marche === null || ($marche['latitude'] ?? null) === null || ($marche['longitude'] ?? null) === null) {
            return false;
        }

        $livraison->update([
            'marche_nom' => $livraison->marche_nom ?? ($marche['nom'] ?? null),
            'marche_ville_normalisee' => Geo::normaliserVille((string) ($marche['ville'] ?? '')),
            'depart_latitude' => (float) $marche['latitude'],
            'depart_longitude' => (float) $marche['longitude'],
        ]);

        return $livraison->marche_ville_normalisee !== null;
    }

    private function marquerSansLivreur(Livraison $livraison, string $raison): void
    {
        $offres = OffreLivraison::query()->where('livraison_id', $livraison->id)->where('tour', $livraison->tour_recherche)->count();

        $livraison->update(['sans_livreur_le' => now()]);

        $this->livraisons->tracer($livraison, 'a_affecter', 'a_affecter', 'Aucun livreur n’a accepte la course ('.$raison.').', null, 'systeme');
        $this->livraisons->publier($livraison, 'livraison.sans_livreur', [
            'raison' => $raison,
            'offres_envoyees' => $offres,
            'tour' => $livraison->tour_recherche,
        ]);
    }

    private function offreDuLivreur(string $offreId, string $livreurId): OffreLivraison
    {
        /** @var OffreLivraison|null $offre */
        $offre = OffreLivraison::query()->find($offreId);

        // Une offre d'un autre livreur n'est jamais révélée : 404.
        if ($offre === null || (string) $offre->livreur_id !== $livreurId) {
            throw new ConflitMetier('Offre introuvable.', 'offre_introuvable', 404);
        }

        return $offre;
    }

    private function offreExpiree(): ConflitMetier
    {
        return new ConflitMetier(
            'Cette offre n’est plus disponible : elle a expire ou un autre livreur l’a acceptee.',
            'offre_expiree',
            409,
        );
    }
}
