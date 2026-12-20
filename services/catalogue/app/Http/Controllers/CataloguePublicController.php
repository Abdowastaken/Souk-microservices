<?php

namespace App\Http\Controllers;

use App\Http\Requests\CataloguePublicRequest;
use App\Http\Resources\ProduitPublicResource;
use App\Models\Offre;
use App\Models\Produit;
use Illuminate\Http\JsonResponse;

/**
 * Catalogue public (/api/catalogue/public/*) : consultable sans compte par les
 * visiteurs et les clients. Seules les offres actives, non épuisées et de
 * fournisseurs non bloqués sont prises en compte ; aucune donnée
 * identifiante du fournisseur n'est exposée.
 */
class CataloguePublicController extends Controller
{
    public function index(CataloguePublicRequest $request): JsonResponse
    {
        $filtres = $request->validated();
        $parPage = (int) ($filtres['per_page'] ?? CataloguePublicRequest::PAR_PAGE_DEFAUT);

        // Un seul passage sur offres, groupé par produit, joint aux produits :
        // pas de requête par produit.
        $agregats = Offre::query()
            ->visiblesAuPublic()
            ->selectRaw('offres.produit_id, COUNT(*) AS nombre_offres, MIN(offres.prix_kg) AS prix_min, '
                .'AVG(offres.prix_kg) AS prix_moyen, MAX(offres.prix_kg) AS prix_max')
            ->groupBy('offres.produit_id');

        $requete = Produit::query()
            ->leftJoinSub($agregats, 'agregats', 'agregats.produit_id', '=', 'produits.id')
            ->where('produits.actif', true)
            ->select(['produits.id', 'produits.nom', 'produits.categorie'])
            ->selectRaw('COALESCE(agregats.nombre_offres, 0) AS nombre_offres, agregats.prix_min, '
                .'agregats.prix_moyen, agregats.prix_max')
            ->when($filtres['categorie'] ?? null, fn ($q, $categorie) => $q->where('produits.categorie', $categorie))
            ->when(
                $filtres['q'] ?? null,
                fn ($q, $recherche) => $q->where('produits.nom', 'like', '%'.self::echapperLike($recherche).'%'),
            );

        if (($filtres['tri'] ?? 'nom') === 'prix') {
            // Produits sans offre en fin de liste.
            $requete->orderByRaw('agregats.prix_min IS NULL')->orderBy('agregats.prix_min');
        }

        $page = $requete->orderBy('produits.nom')->orderBy('produits.id')->paginate($parPage);

        return response()->json([
            'produits' => ProduitPublicResource::collection($page->getCollection())->resolve($request),
            'pagination' => [
                'page' => $page->currentPage(),
                'par_page' => $page->perPage(),
                'total' => $page->total(),
                'derniere_page' => $page->lastPage(),
            ],
        ]);
    }

    public function show(Produit $produit): JsonResponse
    {
        if (! $produit->actif) {
            abort(404);
        }

        $offres = $produit->offres()
            ->visiblesAuPublic()
            ->orderBy('offres.prix_kg')
            ->orderBy('offres.id')
            ->get();

        // Agrégats calculés sur la collection déjà chargée : aucune requête de plus.
        $produit->setAttribute('nombre_offres', $offres->count());
        $produit->setAttribute('prix_min', $offres->min(fn (Offre $offre) => (float) $offre->prix_kg));
        $produit->setAttribute('prix_moyen', $offres->avg(fn (Offre $offre) => (float) $offre->prix_kg));
        $produit->setAttribute('prix_max', $offres->max(fn (Offre $offre) => (float) $offre->prix_kg));
        $produit->setRelation('offres', $offres);

        return response()->json([
            'produit' => new ProduitPublicResource($produit),
        ]);
    }

    private static function echapperLike(string $valeur): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $valeur);
    }
}
