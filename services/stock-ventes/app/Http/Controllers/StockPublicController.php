<?php

namespace App\Http\Controllers;

use App\Exceptions\ServiceIndisponible;
use App\Http\Requests\StockPublicRequest;
use App\Http\Resources\StockPublicResource;
use App\Models\Stock;
use App\Services\ClientAuthUsers;
use App\Services\ClientCatalogue;
use App\Services\ClientMarche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Catalogue public de détail (/api/stock/public), sans compte : ce que les
 * marchands ont en stock, à leur prix de vente. Seuls les stocks dont la
 * quantité est strictement positive sont visibles. Le nom du marchand et du
 * marché sont des compléments d'affichage : une panne d'auth-users ou de
 * marche les laisse à null sans bloquer le catalogue.
 */
class StockPublicController extends Controller
{
    public function __construct(
        private readonly ClientCatalogue $catalogue,
        private readonly ClientAuthUsers $authUsers,
        private readonly ClientMarche $marches,
    ) {}

    public function index(StockPublicRequest $request): JsonResponse
    {
        $filtres = $request->validated();
        $parPage = (int) ($filtres['per_page'] ?? StockPublicRequest::PAR_PAGE_DEFAUT);

        // Le filtre par catégorie exige le catalogue ; sans filtre, une panne
        // du catalogue n'empêche pas d'afficher les produits (catégorie null).
        $categories = ($filtres['categorie'] ?? null) !== null
            ? $this->catalogue->categories()
            : $this->categoriesSiDisponibles();

        $requete = Stock::query()
            ->where('quantite_kg', '>', 0)
            ->when($filtres['marche_id'] ?? null, fn ($q, $marcheId) => $q->where('marche_id', $marcheId))
            ->when(
                $filtres['q'] ?? null,
                fn ($q, $recherche) => $q->where('produit_nom', 'like', '%'.self::echapperLike($recherche).'%'),
            )
            ->when($filtres['categorie'] ?? null, function ($q, $categorie) use ($categories) {
                $ids = array_keys(array_filter($categories, fn (string $c) => $c === $categorie));
                $q->whereIn('produit_id', $ids === [] ? [0] : $ids);
            });

        match ($filtres['tri'] ?? 'nom') {
            'prix' => $requete->orderBy('prix_vente_kg'),
            'prix_desc' => $requete->orderByDesc('prix_vente_kg'),
            default => $requete->orderBy('produit_nom'),
        };

        $page = $requete->orderBy('id')->paginate($parPage);

        $page->getCollection()->each(
            fn (Stock $stock) => $stock->setAttribute('categorie', $categories[(string) $stock->produit_id] ?? null),
        );
        $this->enrichirNoms($page->getCollection());

        return response()->json([
            'produits' => StockPublicResource::collection($page->getCollection())->resolve($request),
            'pagination' => [
                'page' => $page->currentPage(),
                'par_page' => $page->perPage(),
                'total' => $page->total(),
                'derniere_page' => $page->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $produitId): JsonResponse
    {
        $request->validate(['marche_id' => ['nullable', 'integer', 'min:1']]);

        $connu = Stock::query()->where('produit_id', $produitId)->first();

        if (! ctype_digit($produitId) || $connu === null) {
            return response()->json([
                'erreur' => 'Produit introuvable.',
                'code' => 'ressource_introuvable',
            ], 404);
        }

        $categories = $this->categoriesSiDisponibles();

        $stocks = Stock::query()
            ->where('produit_id', $produitId)
            ->where('quantite_kg', '>', 0)
            ->when($request->query('marche_id'), fn ($q, $marcheId) => $q->where('marche_id', $marcheId))
            ->orderBy('prix_vente_kg')
            ->orderBy('id')
            ->get()
            ->each(fn (Stock $stock) => $stock->setAttribute('categorie', $categories[$produitId] ?? null));
        $this->enrichirNoms($stocks);

        return response()->json([
            'produit' => [
                'id' => $produitId,
                'nom' => $connu->produit_nom,
                'categorie' => $categories[$produitId] ?? null,
            ],
            'stocks' => StockPublicResource::collection($stocks)->resolve($request),
        ]);
    }

    /**
     * Complète chaque stock avec le nom du marchand et du marché.
     *
     * @param  iterable<int, Stock>  $stocks
     */
    private function enrichirNoms(iterable $stocks): void
    {
        foreach ($stocks as $stock) {
            $stock->setAttribute('marchand_nom', $this->authUsers->nomMarchand((string) $stock->marchand_id));
            $stock->setAttribute(
                'marche_nom',
                $stock->marche_id !== null ? $this->marches->nomMarche((string) $stock->marche_id) : null,
            );
        }
    }

    /**
     * @return array<string, string>
     */
    private function categoriesSiDisponibles(): array
    {
        try {
            return $this->catalogue->categories();
        } catch (ServiceIndisponible $exception) {
            Log::warning('Catalogue indisponible : catégories non renseignées.', ['erreur' => $exception->getMessage()]);

            return [];
        }
    }

    private static function echapperLike(string $valeur): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $valeur);
    }
}
