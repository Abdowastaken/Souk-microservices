<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client REST vers marche : lecture des règles d'un marché (tolérance de poids
 * et seuils de strikes). Ces valeurs ne sont jamais devinées localement.
 */
class ClientMarche
{
    /**
     * @return array{tolerance_poids_pct: string, seuil_alerte_strikes: int, seuil_suspension_strikes: int, duree_strike_mois: int, statut: string}
     */
    public function regles(string $marcheId): array
    {
        $url = rtrim((string) config('souk.urls.marche'), '/')
            .'/api/marche/marches/'.$marcheId.'/regles';

        try {
            $reponse = Http::withHeaders(['X-Service-Token' => (string) config('souk.service_token')])
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->get($url);
        } catch (ConnectionException $exception) {
            throw new ServiceIndisponible('Le service marche est indisponible.', $exception);
        }

        if ($reponse->status() === 404) {
            throw new ConflitMetier('Marché introuvable.', 'marche_introuvable', 422);
        }

        if (! $reponse->successful()) {
            throw new ServiceIndisponible('marche a refusé la requête interne (HTTP '.$reponse->status().').');
        }

        return [
            'tolerance_poids_pct' => (string) $reponse->json('tolerance_poids_pct'),
            'seuil_alerte_strikes' => (int) $reponse->json('seuil_alerte_strikes'),
            'seuil_suspension_strikes' => (int) $reponse->json('seuil_suspension_strikes'),
            'duree_strike_mois' => (int) $reponse->json('duree_strike_mois'),
            'statut' => (string) $reponse->json('statut'),
        ];
    }
}
