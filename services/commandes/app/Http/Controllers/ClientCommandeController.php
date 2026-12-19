<?php

namespace App\Http\Controllers;

use App\Http\Resources\CommandeResource;
use App\Models\Commande;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Historique des commandes du client connecté (/api/commandes/mes-commandes).
 *
 * Filtres : statut, recherche par numéro, période ; pagination par page.
 * Le détail d'une commande reste servi par GET /api/commandes/{commande}.
 */
class ClientCommandeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'statut' => ['nullable', 'in:en_attente,acceptee,refusee,en_preparation,en_livraison,prete_a_recuperer,livree,receptionnee,litige,annulee'],
            'numero' => ['nullable', 'integer', 'min:1'],
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date', 'after_or_equal:du'],
            'page' => ['nullable', 'integer', 'min:1'],
            'par_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $page = $this->requete($request, $filtres)
            ->paginate((int) ($filtres['par_page'] ?? 10), ['*'], 'page', (int) ($filtres['page'] ?? 1));

        return response()->json([
            'commandes' => CommandeResource::collection(collect($page->items()))->resolve($request),
            'pagination' => [
                'page' => $page->currentPage(),
                'par_page' => $page->perPage(),
                'total' => $page->total(),
                'pages' => $page->lastPage(),
            ],
            'resume' => $this->resume($request),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filtres
     */
    private function requete(Request $request, array $filtres)
    {
        return Commande::query()
            ->with(['lignes', 'livraison'])
            ->where('client_id', UtilisateurConnecte::id($request))
            ->when($filtres['statut'] ?? null, fn ($q, $statut) => $q->where('statut', $statut))
            ->when($filtres['numero'] ?? null, fn ($q, $numero) => $q->where('id', $numero))
            ->when($filtres['du'] ?? null, fn ($q, $du) => $q->whereDate('created_at', '>=', $du))
            ->when($filtres['au'] ?? null, fn ($q, $au) => $q->whereDate('created_at', '<=', $au))
            ->orderByDesc('id');
    }

    /**
     * Compteurs par statut (toutes pages confondues) pour les pastilles de l'écran.
     *
     * @return array{total: int, en_cours: int, livrees: int, annulees: int, montant_total: string}
     */
    private function resume(Request $request): array
    {
        $commandes = Commande::query()
            ->where('client_id', UtilisateurConnecte::id($request))
            ->get(['statut', 'montant_total']);

        $montant = '0.00';

        foreach ($commandes as $commande) {
            if (! in_array($commande->statut, ['refusee', 'annulee'], true)) {
                $montant = bcadd($montant, (string) $commande->montant_total, 2);
            }
        }

        return [
            'total' => $commandes->count(),
            'en_cours' => $commandes->whereIn('statut', ['en_attente', 'acceptee', 'en_preparation', 'en_livraison', 'prete_a_recuperer'])->count(),
            'livrees' => $commandes->whereIn('statut', ['livree', 'receptionnee'])->count(),
            'annulees' => $commandes->whereIn('statut', ['refusee', 'annulee'])->count(),
            'montant_total' => $montant,
        ];
    }
}
