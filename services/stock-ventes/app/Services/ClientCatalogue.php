<?php

namespace App\Services;

use App\Exceptions\ServiceIndisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Client REST vers catalogue : catégorie de chaque produit, pour filtrer le
 * catalogue public de détail (stock-ventes ne connaît que produit_id et
 * produit_nom). Lu sur le catalogue public (tous les produits actifs) et mis
 * en cache quelques minutes : la liste des produits change rarement.
 */
class ClientCatalogue
{
    private const CLE_CACHE = 'catalogue.categories_produits';

    /**
     * @return array<string, string> produit_id => categorie
     */
    public function categories(): array
    {
        return Cache::remember(
            self::CLE_CACHE,
            (int) config('souk.cache_categories_s', 600),
            fn () => $this->chargerCategories(),
        );
    }

    /**
     * @return array<string, string>
     */
    private function chargerCategories(): array
    {
        $url = rtrim((string) config('souk.urls.catalogue'), '/').'/api/catalogue/public/produits';
        $categories = [];
        $page = 1;

        do {
            try {
                $reponse = Http::acceptJson()
                    ->timeout((int) config('souk.timeout_interne'))
                    ->get($url, ['per_page' => 50, 'page' => $page]);
            } catch (ConnectionException $exception) {
                throw new ServiceIndisponible('Le service catalogue est indisponible.', $exception);
            }

            if (! $reponse->successful()) {
                throw new ServiceIndisponible('catalogue a refusé la requête (HTTP '.$reponse->status().').');
            }

            foreach ((array) $reponse->json('produits', []) as $produit) {
                if (isset($produit['id'], $produit['categorie'])) {
                    $categories[(string) $produit['id']] = (string) $produit['categorie'];
                }
            }

            $derniere = (int) $reponse->json('pagination.derniere_page', 1);
            $page++;
        } while ($page <= $derniere && $page <= 20);

        return $categories;
    }
}
