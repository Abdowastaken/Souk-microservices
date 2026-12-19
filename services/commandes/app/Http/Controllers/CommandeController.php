<?php

namespace App\Http\Controllers;

use App\Exceptions\ConflitMetier;
use App\Http\Controllers\Concerns\AccesCommande;
use App\Http\Requests\PaiementRequest;
use App\Http\Requests\ReceptionCommandeRequest;
use App\Http\Requests\StoreCommandeRequest;
use App\Http\Resources\CommandeResource;
use App\Http\Resources\PaiementResource;
use App\Models\Commande;
use App\Services\ServiceCommandes;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cycle de vie des commandes (/api/commandes).
 *
 * Le marchand (ou le client, via le panier) crée, le marchand réceptionne, le
 * fournisseur accepte et fait avancer la
 * commande, le responsable et l'admin consultent. Toutes les actions sont
 * contrôlées par rôle et par propriété de la ressource.
 */
class CommandeController extends Controller
{
    use AccesCommande;

    public function __construct(private readonly ServiceCommandes $service) {}

    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'statut' => ['nullable', 'in:en_attente,acceptee,refusee,en_preparation,en_livraison,prete_a_recuperer,livree,receptionnee,litige,annulee'],
        ]);

        $requete = Commande::query()
            ->with(['lignes', 'livraison', 'paiements', 'reclamations.strike'])
            ->orderByDesc('id');

        match (UtilisateurConnecte::role($request)) {
            'admin' => null,
            'marchand' => $requete->where('marchand_id', UtilisateurConnecte::id($request)),
            'client' => $requete->where('client_id', UtilisateurConnecte::id($request)),
            'fournisseur' => $requete->where('fournisseur_id', $this->fournisseurDuJeton($request)),
            'responsable' => $requete->where('marche_id', (string) UtilisateurConnecte::marcheId($request)),
            default => throw new ConflitMetier('Rôle insuffisant.', 'role_insuffisant', 403),
        };

        if (isset($filtres['statut'])) {
            $requete->where('statut', $filtres['statut']);
        }

        return response()->json([
            'commandes' => CommandeResource::collection($requete->get())->resolve($request),
        ]);
    }

    public function show(Request $request, Commande $commande): JsonResponse
    {
        $this->exigerLecture($request, $commande);

        return response()->json([
            'commande' => new CommandeResource(
                $commande->load(['lignes', 'livraison', 'paiements', 'reclamations.strike'])
            ),
        ]);
    }

    public function store(StoreCommandeRequest $request): JsonResponse
    {
        $marcheId = UtilisateurConnecte::marcheId($request);

        if ($marcheId === null) {
            return response()->json([
                'erreur' => 'Le compte marchand n’est rattaché à aucun marché.',
                'code' => 'marche_manquant',
            ], 422);
        }

        $commande = $this->service->creer(
            $request->validated(),
            UtilisateurConnecte::id($request),
            (string) $marcheId,
        );

        return response()->json(['commande' => new CommandeResource($commande)], 201);
    }

    public function accepter(Request $request, Commande $commande): JsonResponse
    {
        $this->exigerFournisseur($request, $commande);

        return $this->reponse($this->service->accepter($commande));
    }

    public function refuser(Request $request, Commande $commande): JsonResponse
    {
        $this->exigerFournisseur($request, $commande);

        return $this->reponse($this->service->refuser($commande));
    }

    public function preparer(Request $request, Commande $commande): JsonResponse
    {
        $this->exigerFournisseur($request, $commande);

        return $this->reponse($this->service->transition($commande, 'en_preparation'));
    }

    public function expedier(Request $request, Commande $commande): JsonResponse
    {
        $this->exigerFournisseur($request, $commande);

        return $this->reponse($this->service->transition($commande, 'en_livraison'));
    }

    public function prete(Request $request, Commande $commande): JsonResponse
    {
        $this->exigerFournisseur($request, $commande);

        return $this->reponse($this->service->transition($commande, 'prete_a_recuperer'));
    }

    public function livrer(Request $request, Commande $commande): JsonResponse
    {
        $this->exigerFournisseur($request, $commande);

        return $this->reponse($this->service->transition($commande, 'livree'));
    }

    public function annuler(Request $request, Commande $commande): JsonResponse
    {
        $role = UtilisateurConnecte::role($request);

        if ($role === 'fournisseur') {
            $this->exigerFournisseur($request, $commande);

            return $this->reponse($this->service->annuler($commande, true));
        }

        if ($role === 'client') {
            $this->exigerClient($request, $commande);

            return $this->reponse($this->service->annuler($commande, false));
        }

        $this->exigerMarchand($request, $commande);

        return $this->reponse($this->service->annuler($commande, false));
    }

    public function receptionner(ReceptionCommandeRequest $request, Commande $commande): JsonResponse
    {
        $this->exigerMarchand($request, $commande);

        return $this->reponse($this->service->receptionner($commande, $request->validated()['lignes']));
    }

    public function paiements(Request $request, Commande $commande): JsonResponse
    {
        $this->exigerLecture($request, $commande);

        return response()->json([
            'paiements' => PaiementResource::collection($commande->paiements()->orderBy('id')->get())->resolve($request),
            'statut_paiement' => $commande->statut_paiement,
            'montant_total' => $commande->montant_total,
            'montant_paye' => $commande->fresh('paiements')->montantPaye(),
        ]);
    }

    public function enregistrerPaiement(PaiementRequest $request, Commande $commande): JsonResponse
    {
        $this->exigerMarchand($request, $commande);

        $paiement = $this->service->enregistrerPaiement($commande, $request->validated());

        return response()->json([
            'paiement' => new PaiementResource($paiement),
            'commande' => new CommandeResource(
                $commande->fresh(['lignes', 'livraison', 'paiements', 'reclamations.strike'])
            ),
        ], 201);
    }

    private function reponse(Commande $commande): JsonResponse
    {
        return response()->json([
            'commande' => new CommandeResource(
                $commande->load(['lignes', 'livraison', 'paiements', 'reclamations.strike'])
            ),
        ]);
    }
}
