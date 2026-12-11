<?php

namespace App\Services;

use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client REST vers auth-users (URL interne Docker, jeton de service).
 *
 * catalogue ne lit jamais utilisateurs_db : il demande le profil fournisseur
 * au service propriétaire, avec un timeout court et un échec explicite.
 */
class ClientAuthUsers
{
    /**
     * @return array<string, mixed>|null
     */
    public function fournisseur(string $fournisseurId): ?array
    {
        return $this->appeler('/interne/fournisseurs/'.$fournisseurId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fournisseurDeUtilisateur(string $utilisateurId): ?array
    {
        return $this->appeler('/interne/fournisseurs/par-utilisateur/'.$utilisateurId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function appeler(string $chemin): ?array
    {
        $url = rtrim((string) config('souk.urls.auth_users'), '/').$chemin;

        try {
            $reponse = Http::withHeaders(['X-Service-Token' => (string) config('souk.service_token')])
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->get($url);
        } catch (ConnectionException $exception) {
            throw new ServiceIndisponible('Le service auth-users est indisponible.', $exception);
        }

        if ($reponse->status() === 404) {
            return null;
        }

        if (! $reponse->successful()) {
            throw new ServiceIndisponible('auth-users a refusé la requête interne (HTTP '.$reponse->status().').');
        }

        $fournisseur = $reponse->json('fournisseur');

        return is_array($fournisseur) ? $fournisseur : null;
    }
}
