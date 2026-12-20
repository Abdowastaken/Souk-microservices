<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Client REST vers marche (URL interne Docker, jeton de service) : nom
 * d'affichage d'un marché sur le catalogue public de détail. Le complément
 * d'affichage est silencieux : une panne du service marche ne bloque jamais
 * l'affichage des produits (nom null).
 */
class ClientMarche
{
    /** @var array<string, string|null> */
    private array $nomsMarches = [];

    private bool $indisponible = false;

    public function nomMarche(?string $marcheId): ?string
    {
        if ($marcheId === null || $marcheId === '' || $this->indisponible) {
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
            $this->indisponible = true;

            return $this->nomsMarches[$marcheId] = null;
        }

        if (! $reponse->successful()) {
            if ($reponse->serverError()) {
                $this->indisponible = true;
            }

            return $this->nomsMarches[$marcheId] = null;
        }

        $marche = $reponse->json('marche');
        $nom = is_array($marche) ? trim((string) ($marche['nom'] ?? '')) : '';

        return $this->nomsMarches[$marcheId] = $nom !== '' ? $nom : null;
    }
}
