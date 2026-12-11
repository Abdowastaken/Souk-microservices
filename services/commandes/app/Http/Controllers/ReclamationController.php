<?php

namespace App\Http\Controllers;

use App\Exceptions\ConflitMetier;
use App\Http\Controllers\Concerns\AccesCommande;
use App\Http\Requests\ArbitrerReclamationRequest;
use App\Http\Requests\RepondreReclamationRequest;
use App\Http\Resources\ReclamationResource;
use App\Http\Resources\StrikeResource;
use App\Models\Reclamation;
use App\Services\ServiceReclamations;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Réclamations : réponse du fournisseur puis arbitrage du responsable.
 */
class ReclamationController extends Controller
{
    use AccesCommande;

    public function __construct(private readonly ServiceReclamations $service) {}

    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'statut' => ['nullable', 'in:ouverte,contestee,validee,rejetee'],
        ]);

        $requete = Reclamation::query()
            ->with(['commande', 'strike'])
            ->orderByDesc('id');

        match (UtilisateurConnecte::role($request)) {
            'admin' => null,
            'fournisseur' => $requete->whereHas(
                'commande',
                fn ($q) => $q->where('fournisseur_id', $this->fournisseurDuJeton($request)),
            ),
            'responsable' => $requete->whereHas(
                'commande',
                fn ($q) => $q->where('marche_id', (string) UtilisateurConnecte::marcheId($request)),
            ),
            default => throw new ConflitMetier('Rôle insuffisant.', 'role_insuffisant', 403),
        };

        if (isset($filtres['statut'])) {
            $requete->where('statut', $filtres['statut']);
        }

        return response()->json([
            'reclamations' => ReclamationResource::collection($requete->get())->resolve($request),
        ]);
    }

    public function repondre(RepondreReclamationRequest $request, Reclamation $reclamation): JsonResponse
    {
        $this->exigerFournisseur($request, $reclamation->commande);

        $donnees = $request->validated();

        $reclamation = $this->service->repondre(
            $reclamation,
            $donnees['decision'],
            $donnees['reponse_fournisseur'],
        );

        return response()->json([
            'reclamation' => new ReclamationResource($reclamation->load('commande', 'strike')),
        ]);
    }

    public function arbitrer(ArbitrerReclamationRequest $request, Reclamation $reclamation): JsonResponse
    {
        $this->exigerResponsableDuMarche($request, (string) $reclamation->commande->marche_id);

        $resultat = $this->service->arbitrer(
            $reclamation,
            $request->validated()['decision'],
            UtilisateurConnecte::id($request),
        );

        return response()->json([
            'reclamation' => new ReclamationResource($resultat['reclamation']->load('commande')),
            'strike' => $resultat['strike'] ? new StrikeResource($resultat['strike']) : null,
            'etat_strikes' => $resultat['etat'],
        ]);
    }
}
