<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Models\DisponibiliteLivreur;
use App\Models\Livraison;
use App\Support\Geo;
use Illuminate\Support\Facades\DB;

/**
 * Disponibilité et position GPS d'un livreur validé.
 *
 * La ville de sollicitation est celle du marché de rattachement du livreur
 * (fiche interne de marche), normalisée. Pendant une course, la position
 * alimente l'alerte de proximité (une seule fois, à RAYON_PROCHE_M mètres au
 * plus, précision PRECISION_MAX_M mètres au plus). Le client ne voit jamais
 * ces positions.
 */
class ServiceDisponibilite
{
    public function __construct(
        private readonly ClientsInternes $internes,
        private readonly DispatchLivraison $dispatch,
        private readonly ServiceLivraisons $livraisons,
    ) {}

    public function etat(string $livreurId): ?DisponibiliteLivreur
    {
        return DisponibiliteLivreur::query()->find($livreurId);
    }

    public function courseActive(string $livreurId): ?Livraison
    {
        return Livraison::query()
            ->where('livreur_id', $livreurId)
            ->whereIn('statut', Livraison::STATUTS_ACTIFS)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $livreur  fiche interne (auth-users), déjà validée
     */
    public function changer(string $livreurId, array $livreur, bool $disponible, ?float $latitude, ?float $longitude, ?float $precision): DisponibiliteLivreur
    {
        if (! $disponible && $this->courseActive($livreurId) !== null) {
            throw new ConflitMetier(
                'Vous avez une course en cours : terminez-la avant de vous rendre indisponible.',
                'course_en_cours',
                409,
            );
        }

        $attributs = ['disponible' => $disponible];

        if ($disponible) {
            $marcheId = $livreur['marche_id'] ?? null;

            if ($marcheId === null || $marcheId === '') {
                throw new ConflitMetier('Votre compte n’est rattache a aucun marche.', 'livreur_sans_marche', 409);
            }

            $marche = $this->internes->marche((string) $marcheId);
            $ville = Geo::normaliserVille($marche['ville'] ?? null);

            if ($marche === null || $ville === null) {
                throw new ConflitMetier('Le marche de rattachement est introuvable.', 'marche_introuvable', 409);
            }

            $attributs += [
                'marche_id' => (string) $marcheId,
                'ville_normalisee' => $ville,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'precision_m' => $precision,
                'position_maj_le' => now(),
            ];
        }

        $etat = DB::transaction(function () use ($livreurId, $attributs) {
            DisponibiliteLivreur::query()->lockForUpdate()->find($livreurId);

            return DisponibiliteLivreur::query()->updateOrCreate(['livreur_id' => $livreurId], $attributs);
        });

        if (! $disponible) {
            $this->dispatch->retirerOffresDuLivreur($livreurId);
        }

        return $etat->fresh();
    }

    /**
     * @return array{etat: DisponibiliteLivreur, course: Livraison|null, proche_signale: bool}
     */
    public function position(string $livreurId, float $latitude, float $longitude, float $precision): array
    {
        $course = $this->courseActive($livreurId);
        $etat = DisponibiliteLivreur::query()->find($livreurId);

        if ($course === null && ($etat === null || ! $etat->disponible)) {
            throw new ConflitMetier(
                'Activez votre disponibilite avant d’envoyer votre position.',
                'livreur_indisponible',
                409,
            );
        }

        $etat = DisponibiliteLivreur::query()->updateOrCreate(['livreur_id' => $livreurId], [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'precision_m' => $precision,
            'position_maj_le' => now(),
        ]);

        $procheSignale = false;

        if ($course !== null
            && $course->statut === 'en_cours'
            && $course->proche_notifie_le === null
            && $course->destination_latitude !== null
            && $precision <= (int) config('livraison.precision_max_m')) {
            $distance = Geo::distanceM($latitude, $longitude, (float) $course->destination_latitude, (float) $course->destination_longitude);

            if ($distance <= (int) config('livraison.rayon_proche_m')) {
                $procheSignale = $this->livraisons->signalerProximite($course, (int) round($distance));
            }
        }

        return [
            'etat' => $etat->fresh(),
            'course' => $course?->fresh(),
            'proche_signale' => $procheSignale,
        ];
    }
}
