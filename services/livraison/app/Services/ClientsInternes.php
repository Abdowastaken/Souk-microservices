<?php

namespace App\Services;

use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Appels internes (jeton de service, URL Docker) vers auth-users et marche,
 * mis en cache CACHE_INTERNE_S secondes (60 au plus) : validation d'un
 * livreur et fiche d'un marché. livraison n'accède jamais à leurs bases.
 * Une indisponibilité remonte en ServiceIndisponible (503), jamais devinée.
 */
class ClientsInternes
{
    /**
     * GET /interne/livreurs/{id} (auth-users) : statut_validation, statut du
     * compte, marche_id, prenom, nom, telephone, type_vehicule. Jamais le CIN
     * ni l'email.
     *
     * @return array<string, mixed>|null
     */
    public function livreur(string $livreurId): ?array
    {
        return $this->enCache('livreur:'.$livreurId, fn () => $this->appeler(
            (string) config('souk.urls.auth_users'),
            '/interne/livreurs/'.$livreurId,
            'livreur',
            'auth-users',
        ));
    }

    /**
     * GET /interne/marches/{id} (marche) : nom, adresse, ville, latitude, longitude.
     *
     * @return array<string, mixed>|null
     */
    public function marche(string $marcheId): ?array
    {
        return $this->enCache('marche:'.$marcheId, fn () => $this->appeler(
            (string) config('souk.urls.marche'),
            '/interne/marches/'.$marcheId,
            'marche',
            'marche',
        ));
    }

    public function oublierLivreur(string $livreurId): void
    {
        Cache::forget('livraison:interne:livreur:'.$livreurId);
    }

    /**
     * Le résultat « introuvable » est mis en cache comme le reste (false),
     * une erreur de service ne l'est jamais.
     *
     * @param  callable(): ?array<string, mixed>  $lecture
     * @return array<string, mixed>|null
     */
    private function enCache(string $cle, callable $lecture): ?array
    {
        $valeur = Cache::remember(
            'livraison:interne:'.$cle,
            max(1, (int) config('livraison.cache_interne_s')),
            fn () => $lecture() ?? false,
        );

        return is_array($valeur) ? $valeur : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function appeler(string $base, string $chemin, string $cle, string $service): ?array
    {
        try {
            $reponse = Http::withHeaders(['X-Service-Token' => (string) config('souk.service_token')])
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->get(rtrim($base, '/').$chemin);
        } catch (ConnectionException $exception) {
            throw new ServiceIndisponible('Le service '.$service.' est indisponible.', $exception);
        }

        if ($reponse->status() === 404) {
            return null;
        }

        if (! $reponse->successful()) {
            throw new ServiceIndisponible($service.' a refusé la requête interne (HTTP '.$reponse->status().').');
        }

        $donnees = $reponse->json($cle);

        return is_array($donnees) ? $donnees : null;
    }
}
