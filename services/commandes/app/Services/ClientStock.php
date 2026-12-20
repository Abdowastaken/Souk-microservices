<?php

namespace App\Services;

use App\Exceptions\ConflitMetier;
use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Client REST vers stock-ventes (URL interne Docker, jeton de service) pour
 * les commandes client :
 *  - stocksLot : prix et quantités relus à chaque lecture du panier ;
 *  - reserver : décrémentation atomique à la validation (409 stock_insuffisant
 *    avec le détail par ligne) ;
 *  - liberer / perte : sort de la marchandise réservée (idempotents).
 *
 * Toute indisponibilité remonte en 503 : jamais de prix ni de stock devinés.
 */
class ClientStock
{
    /**
     * @param  array<int, int|string>  $stockIds
     * @return array<string, array<string, mixed>> stock_id => stock
     */
    public function stocksLot(array $stockIds): array
    {
        if ($stockIds === []) {
            return [];
        }

        $reponse = $this->post('/api/stock/interne/stocks/lot', ['stock_ids' => array_values(array_unique($stockIds))]);

        if (! $reponse->successful()) {
            throw $this->erreur($reponse, 'stock_indisponible', 503);
        }

        $parId = [];

        foreach ((array) $reponse->json('stocks', []) as $stock) {
            $parId[(string) $stock['id']] = $stock;
        }

        return $parId;
    }

    /**
     * @param  array<int, array{stock_id: string, quantite_kg: string}>  $lignes
     * @return array<string, mixed>
     */
    public function reserver(string $commandeClientId, string $marchandId, array $lignes): array
    {
        $reponse = $this->post('/api/stock/interne/reservations-client', [
            'commande_client_id' => $commandeClientId,
            'marchand_id' => $marchandId,
            'lignes' => $lignes,
        ]);

        if (! $reponse->successful()) {
            // stock_insuffisant (409) et stock_autre_marchand (422) gardent
            // leur code et leur détail pour être affichés au client.
            throw new ConflitMetier(
                (string) $reponse->json('erreur', 'Réservation du stock impossible.'),
                (string) $reponse->json('code', 'reservation_refusee'),
                $reponse->status() === 409 ? 409 : 422,
                is_array($reponse->json('details')) ? $reponse->json('details') : null,
            );
        }

        $donnees = $reponse->json();

        return is_array($donnees) ? $donnees : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function liberer(string $commandeClientId): array
    {
        return $this->cloturer($commandeClientId, 'liberer');
    }

    /**
     * @return array<string, mixed>
     */
    public function perte(string $commandeClientId): array
    {
        return $this->cloturer($commandeClientId, 'perte');
    }

    /**
     * @return array<string, mixed>
     */
    private function cloturer(string $commandeClientId, string $action): array
    {
        $reponse = $this->post('/api/stock/interne/reservations-client/'.$commandeClientId.'/'.$action, []);

        if (! $reponse->successful()) {
            throw $this->erreur($reponse, 'stock_indisponible', $reponse->status() === 409 ? 409 : 503);
        }

        $donnees = $reponse->json();

        return is_array($donnees) ? $donnees : [];
    }

    /**
     * @param  array<string, mixed>  $corps
     */
    private function post(string $chemin, array $corps): Response
    {
        $url = rtrim((string) config('souk.urls.stock_ventes'), '/').$chemin;

        try {
            return Http::withHeaders(['X-Service-Token' => (string) config('souk.service_token')])
                ->acceptJson()
                ->timeout((int) config('souk.timeout_interne'))
                ->post($url, $corps);
        } catch (ConnectionException $exception) {
            throw new ServiceIndisponible('Le service stock-ventes est indisponible.', $exception);
        }
    }

    private function erreur(Response $reponse, string $codeDefaut, int $statut): ConflitMetier
    {
        return new ConflitMetier(
            (string) $reponse->json('erreur', 'Le service stock-ventes a refusé la requête.'),
            (string) $reponse->json('code', $codeDefaut),
            $statut,
        );
    }
}
