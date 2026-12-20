<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Client REST vers marche : lecture des règles d'un marché (tolérance de poids
 * et seuils de strikes) et de sa fiche interne (nom, ville, coordonnées GPS,
 * point de départ des livraisons). Ces valeurs ne sont jamais devinées localement.
 */
class ClientMarche
{
    /** @var array<string, string|null> */
    private array $nomsMarches = [];

    private bool $nomsIndisponibles = false;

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

    /**
     * Fiche interne d'un marché (GET /interne/marches/{id}, jeton de service).
     *
     * @return array{id: string, nom: string, adresse: string|null, ville: string, latitude: float|null, longitude: float|null}|null
     */
    public function marche(string $marcheId): ?array
    {
        $url = rtrim((string) config('souk.urls.marche'), '/').'/interne/marches/'.$marcheId;

        try {
            $reponse = Http::withHeaders(['X-Service-Token' => (string) config('souk.service_token')])
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->get($url);
        } catch (ConnectionException $exception) {
            throw new ServiceIndisponible('Le service marche est indisponible.', $exception);
        }

        if ($reponse->status() === 404) {
            return null;
        }

        if (! $reponse->successful()) {
            throw new ServiceIndisponible('marche a refusé la requête interne (HTTP '.$reponse->status().').');
        }

        $marche = $reponse->json('marche');

        return is_array($marche) ? $marche : null;
    }

    /**
     * Nom d'affichage d'un marché, ou null si le service marche est
     * indisponible ou ne connaît pas ce marché. Jamais bloquant.
     */
    public function nomMarche(?string $marcheId): ?string
    {
        if ($marcheId === null || $marcheId === '' || $this->nomsIndisponibles) {
            return null;
        }

        if (array_key_exists($marcheId, $this->nomsMarches)) {
            return $this->nomsMarches[$marcheId];
        }

        $url = rtrim((string) config('souk.urls.marche'), '/').'/interne/marches/'.$marcheId;

        try {
            $reponse = Http::withHeaders(['X-Service-Token' => (string) config('souk.service_token')])
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->get($url);
        } catch (Throwable) {
            $this->nomsIndisponibles = true;

            return $this->nomsMarches[$marcheId] = null;
        }

        if (! $reponse->successful()) {
            if ($reponse->serverError()) {
                $this->nomsIndisponibles = true;
            }

            return $this->nomsMarches[$marcheId] = null;
        }

        $marche = $reponse->json('marche');
        $nom = is_array($marche) ? trim((string) ($marche['nom'] ?? '')) : '';

        return $this->nomsMarches[$marcheId] = $nom !== '' ? $nom : null;
    }
}
