<?php

namespace App\Services;

use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Client REST vers auth-users (URL interne Docker, jeton de service) :
 * marché d'un marchand, pour rattacher les stocks existants à leur marché, et
 * nom d'affichage des marchands sur le catalogue public (repli silencieux).
 */
class ClientAuthUsers
{
    /** @var array<string, string|null> */
    private array $nomsMarchands = [];

    private bool $indisponible = false;

    /**
     * @return array{id: string, marche_id: string|null, statut: string}|null
     */
    public function marchand(string $marchandId): ?array
    {
        $url = rtrim((string) config('souk.urls.auth_users'), '/').'/interne/marchands/'.$marchandId;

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

        $marchand = $reponse->json('marchand');

        return is_array($marchand) ? $marchand : null;
    }

    /**
     * Nom d'affichage « Prénom Nom » d'un marchand, ou null si auth-users est
     * indisponible ou ne connaît pas ce marchand. Un catalogue public ne doit
     * jamais échouer à cause de ce complément d'affichage.
     */
    public function nomMarchand(?string $marchandId): ?string
    {
        if ($marchandId === null || $marchandId === '' || $this->indisponible) {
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
            $this->indisponible = true;

            return $this->nomsMarchands[$marchandId] = null;
        }

        if (! $reponse->successful()) {
            if ($reponse->serverError()) {
                $this->indisponible = true;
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
