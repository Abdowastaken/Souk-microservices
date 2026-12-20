<?php

namespace App\Services;

use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client REST vers auth-users (URL interne Docker, jeton de service) :
 * marché d'un marchand, pour rattacher les stocks existants à leur marché.
 */
class ClientAuthUsers
{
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
}
