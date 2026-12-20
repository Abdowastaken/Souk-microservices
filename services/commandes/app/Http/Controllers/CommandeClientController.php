<?php

namespace App\Http\Controllers;

use App\Exceptions\ConflitMetier;
use App\Http\Requests\DecisionStockRequest;
use App\Http\Requests\ListeCommandesClientRequest;
use App\Http\Requests\MotifCommandeClientRequest;
use App\Http\Resources\CommandeClientResource;
use App\Models\CommandeClient;
use App\Services\ServiceCommandesClient;
use App\Support\UtilisateurConnecte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Commandes client (/api/commandes/client).
 *
 * Périmètre :
 *  - client : ses commandes ; annulation tant qu'elle est en attente ;
 *  - marchand : les commandes reçues ; toutes les transitions et la décision
 *    de stock ;
 *  - responsable : lecture des commandes de son marché ;
 *  - admin : lecture globale.
 */
class CommandeClientController extends Controller
{
    public function __construct(private readonly ServiceCommandesClient $service) {}

    /**
     * Client : les siennes. Admin : toutes. Responsable : son marché.
     */
    public function index(ListeCommandesClientRequest $request): JsonResponse
    {
        $requete = CommandeClient::query();

        match (UtilisateurConnecte::role($request)) {
            'client' => $requete->where('client_id', UtilisateurConnecte::id($request)),
            'responsable' => $requete->where('marche_id', (string) UtilisateurConnecte::marcheId($request)),
            'admin' => null,
            default => throw new ConflitMetier('Rôle insuffisant.', 'role_insuffisant', 403),
        };

        return $this->page($request, $requete);
    }

    /**
     * Marchand : commandes reçues.
     */
    public function recues(ListeCommandesClientRequest $request): JsonResponse
    {
        return $this->page($request, CommandeClient::query()->where('marchand_id', UtilisateurConnecte::id($request)));
    }

    public function show(Request $request, CommandeClient $commande): JsonResponse
    {
        $this->exigerLecture($request, $commande);

        return response()->json(['commande' => new CommandeClientResource($this->service->charger($commande))]);
    }

    /**
     * Même URL pour les deux rôles : le client annule une commande en attente,
     * le marchand annule avec un motif jusqu'à prete_a_livrer.
     */
    public function annuler(Request $request, CommandeClient $commande): JsonResponse
    {
        if (UtilisateurConnecte::role($request) === 'marchand') {
            $this->exigerMarchand($request, $commande);
            $motif = $request->validate(
                (new MotifCommandeClientRequest)->rules(),
                (new MotifCommandeClientRequest)->messages(),
            )['motif'];

            return $this->repondre($this->service->annulerParMarchand($commande, UtilisateurConnecte::id($request), $motif));
        }

        $this->exigerClient($request, $commande);

        return $this->repondre($this->service->annulerParClient($commande, UtilisateurConnecte::id($request)));
    }

    public function accepter(Request $request, CommandeClient $commande): JsonResponse
    {
        $this->exigerMarchand($request, $commande);

        return $this->repondre($this->service->accepter($commande, UtilisateurConnecte::id($request)));
    }

    public function refuser(MotifCommandeClientRequest $request, CommandeClient $commande): JsonResponse
    {
        $this->exigerMarchand($request, $commande);

        return $this->repondre($this->service->refuser($commande, UtilisateurConnecte::id($request), $request->validated('motif')));
    }

    public function preparer(Request $request, CommandeClient $commande): JsonResponse
    {
        $this->exigerMarchand($request, $commande);

        return $this->repondre($this->service->preparer($commande, UtilisateurConnecte::id($request)));
    }

    public function prete(Request $request, CommandeClient $commande): JsonResponse
    {
        $this->exigerMarchand($request, $commande);

        return $this->repondre($this->service->prete($commande, UtilisateurConnecte::id($request)));
    }

    public function retraitEffectue(Request $request, CommandeClient $commande): JsonResponse
    {
        $this->exigerMarchand($request, $commande);

        return $this->repondre($this->service->retraitEffectue($commande, UtilisateurConnecte::id($request)));
    }

    public function decisionStock(DecisionStockRequest $request, CommandeClient $commande): JsonResponse
    {
        $this->exigerMarchand($request, $commande);

        return $this->repondre(
            $this->service->decisionStock($commande, UtilisateurConnecte::id($request), $request->validated('decision')),
        );
    }

    private function page(ListeCommandesClientRequest $request, Builder $requete): JsonResponse
    {
        $filtres = $request->validated();

        $page = $requete
            ->with(['lignes', 'historique'])
            ->when($filtres['statut'] ?? null, fn ($q, $statut) => $q->where('statut', $statut))
            ->when($filtres['decision_stock'] ?? null, fn ($q, $decision) => $q->where('decision_stock', $decision))
            ->orderByDesc('id')
            ->paginate((int) ($filtres['per_page'] ?? 20));

        return response()->json([
            'commandes' => CommandeClientResource::collection(
                $page->getCollection()->map(fn (CommandeClient $commande) => $this->service->enrichirNoms($commande)),
            )->resolve($request),
            'pagination' => [
                'page' => $page->currentPage(),
                'par_page' => $page->perPage(),
                'total' => $page->total(),
                'derniere_page' => $page->lastPage(),
            ],
        ]);
    }

    private function repondre(CommandeClient $commande): JsonResponse
    {
        return response()->json(['commande' => new CommandeClientResource($commande)]);
    }

    private function exigerLecture(Request $request, CommandeClient $commande): void
    {
        $moi = UtilisateurConnecte::id($request);

        $autorise = match (UtilisateurConnecte::role($request)) {
            'admin' => true,
            'client' => $moi === (string) $commande->client_id,
            'marchand' => $moi === (string) $commande->marchand_id,
            'responsable' => $commande->marche_id !== null
                && (string) UtilisateurConnecte::marcheId($request) === (string) $commande->marche_id,
            default => false,
        };

        if (! $autorise) {
            throw new ConflitMetier('Vous n’avez pas accès à cette commande.', 'acces_refuse', 403);
        }
    }

    private function exigerClient(Request $request, CommandeClient $commande): void
    {
        if (UtilisateurConnecte::id($request) !== (string) $commande->client_id) {
            throw new ConflitMetier('Cette commande appartient à un autre client.', 'acces_refuse', 403);
        }
    }

    private function exigerMarchand(Request $request, CommandeClient $commande): void
    {
        if (UtilisateurConnecte::id($request) !== (string) $commande->marchand_id) {
            throw new ConflitMetier('Cette commande a été passée chez un autre marchand.', 'acces_refuse', 403);
        }
    }
}
