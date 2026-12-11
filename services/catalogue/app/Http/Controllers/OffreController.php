<?php

namespace App\Http\Controllers;

use App\Exceptions\ConflitMetier;
use App\Http\Requests\OffreRequest;
use App\Http\Resources\OffreResource;
use App\Models\Offre;
use App\Models\Produit;
use App\Services\ServiceOffres;
use App\Services\ServiceReservations;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Offres fournisseurs.
 *
 * Un fournisseur doit être validé (auth-users) pour publier. Le listing public
 * exclut les fournisseurs bloqués pour le marché du marchand connecté, ainsi
 * que les blocages globaux (marche_id NULL).
 */
class OffreController extends Controller
{
    public function __construct(
        private readonly ServiceOffres $serviceOffres,
        private readonly ServiceReservations $serviceReservations,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'produit_id' => ['nullable', 'integer', 'min:1'],
            'categorie' => ['nullable', 'in:legume,fruit,autre'],
            'fournisseur_id' => ['nullable', 'integer', 'min:1'],
            'qualite' => ['nullable', 'in:extra,premiere,deuxieme'],
        ]);

        $marcheId = UtilisateurConnecte::marcheId($request);
        $bloques = $this->serviceReservations->fournisseursBloques($marcheId);

        $offres = Offre::query()
            ->with('produit')
            ->where('statut', 'active')
            ->where('quantite_disponible_kg', '>', 0)
            ->whereHas('produit', fn ($q) => $q->where('actif', true))
            ->when($filtres['produit_id'] ?? null, fn ($q, $id) => $q->where('produit_id', $id))
            ->when($filtres['fournisseur_id'] ?? null, fn ($q, $id) => $q->where('fournisseur_id', $id))
            ->when($filtres['qualite'] ?? null, fn ($q, $qualite) => $q->where('qualite', $qualite))
            ->when(
                $filtres['categorie'] ?? null,
                fn ($q, $categorie) => $q->whereHas('produit', fn ($p) => $p->where('categorie', $categorie)),
            )
            ->when($bloques !== [], fn ($q) => $q->whereNotIn('fournisseur_id', $bloques))
            ->orderBy('prix_kg')
            ->limit(200)
            ->get();

        return response()->json([
            'offres' => OffreResource::collection($offres)->resolve($request),
            'fournisseurs_bloques' => $bloques,
        ]);
    }

    public function miennes(Request $request): JsonResponse
    {
        $fournisseur = $this->serviceOffres->fournisseurDuCompte(UtilisateurConnecte::id($request));

        $offres = Offre::query()
            ->with('produit')
            ->where('fournisseur_id', (string) $fournisseur['id'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'fournisseur' => $fournisseur,
            'offres' => OffreResource::collection($offres)->resolve($request),
        ]);
    }

    public function store(OffreRequest $request): JsonResponse
    {
        $fournisseur = $this->serviceOffres->fournisseurDuCompte(UtilisateurConnecte::id($request));
        $this->serviceOffres->exigerValidation($fournisseur);

        $donnees = $request->validated();

        $produit = Produit::find($donnees['produit_id']);

        if (! $produit || ! $produit->actif) {
            throw new ConflitMetier('Ce produit n’est pas disponible au catalogue.', 'produit_indisponible', 422);
        }

        $offre = Offre::create([
            'fournisseur_id' => (string) $fournisseur['id'],
            'produit_id' => (string) $produit->id,
            'quantite_disponible_kg' => $donnees['quantite_disponible_kg'],
            'quantite_min_kg' => $donnees['quantite_min_kg'] ?? '1.000',
            'prix_kg' => $donnees['prix_kg'],
            'qualite' => $donnees['qualite'] ?? 'premiere',
            'date_publication' => now(),
            'date_disponibilite' => $donnees['date_disponibilite'] ?? null,
            'statut' => 'active',
        ]);

        return response()->json([
            'offre' => new OffreResource($offre->load('produit')),
            'fournisseur' => $fournisseur,
        ], 201);
    }

    public function update(OffreRequest $request, string $offre): JsonResponse
    {
        $fournisseur = $this->serviceOffres->fournisseurDuCompte(UtilisateurConnecte::id($request));
        $modele = $this->serviceOffres->offreDuFournisseur($offre, (string) $fournisseur['id']);

        if ($modele->statut === 'retiree') {
            throw new ConflitMetier('Une offre retirée ne peut plus être modifiée.', 'offre_retiree', 409);
        }

        $donnees = $request->validated();
        unset($donnees['produit_id']);

        $disponible = $donnees['quantite_disponible_kg'] ?? (string) $modele->quantite_disponible_kg;
        $minimum = $donnees['quantite_min_kg'] ?? (string) $modele->quantite_min_kg;

        if (bccomp((string) $minimum, (string) $disponible, 3) > 0) {
            throw new ConflitMetier(
                'La quantité minimum dépasse la quantité disponible.',
                'quantite_min_invalide',
                422,
            );
        }

        $modele->update($donnees);

        return response()->json(['offre' => new OffreResource($modele->fresh('produit'))]);
    }

    public function masquer(string $offre, Request $request): JsonResponse
    {
        $modele = $this->offreDuCompte($request, $offre);

        if ($modele->statut === 'retiree') {
            throw new ConflitMetier('Une offre retirée ne peut plus être masquée.', 'offre_retiree', 409);
        }

        $modele->update(['statut' => 'masquee']);

        return response()->json(['offre' => new OffreResource($modele->fresh('produit'))]);
    }

    public function publier(string $offre, Request $request): JsonResponse
    {
        $fournisseur = $this->serviceOffres->fournisseurDuCompte(UtilisateurConnecte::id($request));
        $this->serviceOffres->exigerValidation($fournisseur);

        $modele = $this->serviceOffres->offreDuFournisseur($offre, (string) $fournisseur['id']);

        if ($modele->statut === 'retiree') {
            throw new ConflitMetier('Une offre retirée ne peut plus être republiée.', 'offre_retiree', 409);
        }

        if (bccomp((string) $modele->quantite_disponible_kg, '0', 3) <= 0) {
            throw new ConflitMetier('Cette offre est épuisée : mettez à jour la quantité.', 'offre_epuisee', 409);
        }

        $modele->update(['statut' => 'active', 'date_publication' => now()]);

        return response()->json(['offre' => new OffreResource($modele->fresh('produit'))]);
    }

    public function retirer(string $offre, Request $request): JsonResponse
    {
        $modele = $this->offreDuCompte($request, $offre);
        $modele->update(['statut' => 'retiree']);

        return response()->json(['offre' => new OffreResource($modele->fresh('produit'))]);
    }

    private function offreDuCompte(Request $request, string $offre): Offre
    {
        $fournisseur = $this->serviceOffres->fournisseurDuCompte(UtilisateurConnecte::id($request));

        return $this->serviceOffres->offreDuFournisseur($offre, (string) $fournisseur['id']);
    }
}
