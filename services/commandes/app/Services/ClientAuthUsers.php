<?php

namespace App\Services;

use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Client REST vers auth-users (URL interne Docker, jeton de service).
 * commandes n'accède jamais à utilisateurs_db : il demande le profil
 * fournisseur, ou l'identité minimale d'un client, au service propriétaire,
 * avec timeout court et échec explicite. Le nom d'affichage d'un marchand
 * est un complément facultatif : son absence ne fait jamais échouer la requête.
 */
class ClientAuthUsers
{
    /** @var array<string, string|null> */
    private array $nomsMarchands = [];

    private bool $nomsIndisponibles = false;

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
     * Client final : prénom, nom, téléphone et ville uniquement (jamais le CIN,
     * l'email ni l'adresse complète).
     *
     * @return array{id: string, prenom: string|null, nom: string|null, telephone: string|null, ville: string|null, statut: string}|null
     */
    public function client(string $clientId): ?array
    {
        return $this->appeler('/interne/clients/'.$clientId, 'client');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function appeler(string $chemin, string $cle = 'fournisseur'): ?array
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

        $donnees = $reponse->json($cle);

        return is_array($donnees) ? $donnees : null;
    }

    /**
     * Nom d'affichage « Prénom Nom » d'un marchand, ou null si auth-users est
     * indisponible ou ne connaît pas ce marchand. Jamais bloquant.
     */
    public function nomMarchand(?string $marchandId): ?string
    {
        if ($marchandId === null || $marchandId === '' || $this->nomsIndisponibles) {
            return null;
        }

        if (array_key_exists($marchandId, $this->nomsMarchands)) {
            return $this->nomsMarchands[$marchandId];
        }

        $url = rtrim((string) config('souk.urls.auth_users'), '/').'/interne/marchands/'.$marchandId;

        try {
            $reponse = Http::withHeaders(['X-Service-Token' => (string) config('souk.service_token')])
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->get($url);
        } catch (Throwable) {
            $this->nomsIndisponibles = true;

            return $this->nomsMarchands[$marchandId] = null;
        }

        if (! $reponse->successful()) {
            if ($reponse->serverError()) {
                $this->nomsIndisponibles = true;
            }

            return $this->nomsMarchands[$marchandId] = null;
        }

        $marchand = $reponse->json('marchand');
        $nom = is_array($marchand)
            ? trim((string) ($marchand['prenom'] ?? '').' '.(string) ($marchand['nom'] ?? ''))
            : '';

        return $this->nomsMarchands[$marchandId] = $nom !== '' ? $nom : null;
    }
}
