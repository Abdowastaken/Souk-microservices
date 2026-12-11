<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesMarche;
use App\Http\Requests\GenererLoyersRequest;
use App\Http\Requests\LoyerPaiementRequest;
use App\Http\Resources\LoyerResource;
use App\Models\Loyer;
use App\Models\Marche;
use App\Support\UtilisateurConnecte;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Loyers mensuels des boutiques occupées.
 * La génération est idempotente : un loyer déjà créé pour (boutique, mois)
 * n'est jamais dupliqué (uq_loyers_boutique_mois).
 */
class LoyerController extends Controller
{
    use AccesMarche;

    public function index(Request $request, Marche $marche): JsonResponse
    {
        if ($refus = $this->accesRefuse($request, (string) $marche->id)) {
            return $refus;
        }

        $filtres = $request->validate([
            'mois' => ['nullable', 'date_format:Y-m'],
            'statut' => ['nullable', 'in:a_payer,paye,en_retard'],
        ]);

        $boutiqueIds = $marche->boutiques()->pluck('id');

        $loyers = Loyer::query()
            ->with('boutique')
            ->whereIn('boutique_id', $boutiqueIds)
            ->when($filtres['mois'] ?? null, fn ($q, $mois) => $q->where('mois', $mois.'-01'))
            ->when($filtres['statut'] ?? null, fn ($q, $statut) => $q->where('statut', $statut))
            ->orderByDesc('mois')
            ->orderBy('boutique_id')
            ->get();

        return response()->json([
            'loyers' => LoyerResource::collection($loyers)->resolve($request),
        ]);
    }

    /**
     * Loyers des boutiques du marchand connecté.
     * Aucune donnée d'un autre marchand ne doit apparaître.
     */
    public function miens(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'mois' => ['nullable', 'date_format:Y-m'],
            'statut' => ['nullable', 'in:a_payer,paye,en_retard'],
        ]);

        $marchandId = UtilisateurConnecte::id($request);

        $loyers = Loyer::query()
            ->with('boutique')
            ->whereHas('boutique', fn ($q) => $q->where('marchand_id', $marchandId))
            ->when($filtres['mois'] ?? null, fn ($q, $mois) => $q->where('mois', $mois.'-01'))
            ->when($filtres['statut'] ?? null, fn ($q, $statut) => $q->where('statut', $statut))
            ->orderByDesc('mois')
            ->orderBy('boutique_id')
            ->get();

        return response()->json([
            'loyers' => LoyerResource::collection($loyers)->resolve($request),
        ]);
    }

    public function generer(GenererLoyersRequest $request, Marche $marche): JsonResponse
    {
        if ($refus = $this->accesRefuse($request, (string) $marche->id)) {
            return $refus;
        }

        $mois = CarbonImmutable::createFromFormat('Y-m', $request->validated()['mois'])
            ->startOfMonth()
            ->toDateString();

        $crees = 0;
        $existants = 0;

        DB::transaction(function () use ($marche, $mois, &$crees, &$existants) {
            $boutiques = $marche->boutiques()
                ->where('statut', 'occupee')
                ->whereNotNull('marchand_id')
                ->get();

            foreach ($boutiques as $boutique) {
                $loyer = Loyer::firstOrCreate(
                    ['boutique_id' => $boutique->id, 'mois' => $mois],
                    ['montant' => $boutique->loyer_mensuel, 'statut' => 'a_payer'],
                );

                $loyer->wasRecentlyCreated ? $crees++ : $existants++;
            }

            // Tout loyer échu et non payé passe en retard.
            Loyer::query()
                ->whereIn('boutique_id', $marche->boutiques()->pluck('id'))
                ->where('statut', 'a_payer')
                ->where('mois', '<', now()->startOfMonth()->toDateString())
                ->update(['statut' => 'en_retard']);
        });

        return response()->json([
            'marche_id' => (string) $marche->id,
            'mois' => $mois,
            'loyers_crees' => $crees,
            'loyers_existants' => $existants,
        ], $crees > 0 ? 201 : 200);
    }

    public function paiement(LoyerPaiementRequest $request, Loyer $loyer): JsonResponse
    {
        if ($refus = $this->accesRefuse($request, (string) $loyer->boutique->marche_id)) {
            return $refus;
        }

        $donnees = $request->validated();

        $loyer->update([
            'statut' => $donnees['statut'],
            'date_paiement' => $donnees['statut'] === 'paye'
                ? ($donnees['date_paiement'] ?? now()->toDateString())
                : null,
        ]);

        return response()->json(['loyer' => new LoyerResource($loyer->fresh()->load('boutique'))]);
    }
}
