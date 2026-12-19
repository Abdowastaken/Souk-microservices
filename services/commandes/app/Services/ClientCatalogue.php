<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Client REST vers catalogue (URL interne Docker, jeton de service).
 *
 * - offres/lot : copie produit_nom et prix_kg à la création de la commande ;
 * - reservations : décrémente le stock à l'acceptation ;
 * - liberer : restitue le stock lors d'une annulation.
 *
 * Toute indisponibilité remonte en 503 : jamais de valeur par défaut métier.
 */
class ClientCatalogue
{
    /**
     * @param  array<int, int|string>  $offreIds
     * @return array<int, array<string, mixed>>
     */
    public function offresLot(array $offreIds): array
    {
        $url = $this->url('/interne/offres/lot');

        try {
            $reponse = Http::withHeaders($this->entetes())
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->post($url, ['offre_ids' => array_values($offreIds)]);
        } catch (ConnectionException $exception) {
            throw new ServiceIndisponible('Le service catalogue est indisponible.', $exception);
        }

        if (! $reponse->successful()) {
            throw $this->erreur($reponse, 'catalogue_indisponible');
        }

        $offres = $reponse->json('offres');

        return is_array($offres) ? $offres : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function reserver(string $commandeId, string $offreId, string $quantiteKg, ?string $marcheId): array
    {
        $url = $this->url('/api/catalogue/reservations');

        try {
            $reponse = Http::withHeaders($this->entetes())
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->post($url, [
                    'commande_id' => $commandeId,
                    'offre_id' => $offreId,
                    'quantite_kg' => $quantiteKg,
                    'marche_id' => $marcheId,
                ]);
        } catch (ConnectionException $exception) {
            throw new ServiceIndisponible('Le service catalogue est indisponible.', $exception);
        }

        if (! $reponse->successful()) {
            // Un refus de réservation devient un 422 côté commandes : la
            // commande n'est pas acceptée et le marchand doit la corriger.
            throw new ConflitMetier(
                (string) $reponse->json('erreur', 'Réservation de stock impossible.'),
                (string) $reponse->json('code', 'reservation_refusee'),
                422,
            );
        }

        $donnees = $reponse->json();

        return is_array($donnees) ? $donnees : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function liberer(string $commandeId): array
    {
        $url = $this->url('/api/catalogue/reservations/'.$commandeId.'/liberer');

        try {
            $reponse = Http::withHeaders($this->entetes())
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->post($url);
        } catch (ConnectionException $exception) {
            throw new ServiceIndisponible('Le service catalogue est indisponible.', $exception);
        }

        if (! $reponse->successful()) {
            throw $this->erreur($reponse, 'catalogue_indisponible');
        }

        $donnees = $reponse->json();

        return is_array($donnees) ? $donnees : [];
    }

    /**
     * @return array<string, string>
     */
    private function entetes(): array
    {
        return ['X-Service-Token' => (string) config('souk.service_token')];
    }

    private function url(string $chemin): string
    {
        return rtrim((string) config('souk.urls.catalogue'), '/').$chemin;
    }

    private function erreur(Response $reponse, string $codeDefaut): ConflitMetier
    {
        return new ConflitMetier(
            (string) $reponse->json('erreur', 'Le service catalogue a refusé la requête.'),
            (string) $reponse->json('code', $codeDefaut),
            422,
        );
    }
}
