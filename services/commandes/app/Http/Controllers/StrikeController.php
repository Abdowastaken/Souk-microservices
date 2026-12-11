<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesCommande;
use App\Http\Requests\SuspendreFournisseurRequest;
use App\Http\Resources\SuspensionResource;
use App\Services\ServiceReclamations;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Strikes et suspensions d'un fournisseur sur un marché.
 *
 * Le responsable ne peut agir que sur son marché (claim JWT) ; l'admin doit
 * préciser le marché en query string.
 */
class StrikeController extends Controller
{
    use AccesCommande;

    public function __construct(private readonly ServiceReclamations $service) {}

    public function index(Request $request, string $fournisseur): JsonResponse
    {
        // Un fournisseur ne consulte que ses propres strikes, marché par marché.
        if (UtilisateurConnecte::role($request) === 'fournisseur'
            && $this->fournisseurDuJeton($request) !== $fournisseur) {
            return response()->json([
                'erreur' => 'Vous ne pouvez consulter que vos propres strikes.',
                'code' => 'acces_refuse',
            ], 403);
        }

        $marcheId = $this->marcheDemande($request);

        return response()->json([
            'etat' => $this->service->etatStrikes($fournisseur, $marcheId),
        ]);
    }

    public function suspendre(SuspendreFournisseurRequest $request, string $fournisseur): JsonResponse
    {
        if (! UtilisateurConnecte::estAdmin($request) && UtilisateurConnecte::role($request) !== 'responsable') {
            return response()->json([
                'erreur' => 'Action réservée au responsable du marché.',
                'code' => 'role_insuffisant',
            ], 403);
        }

        $marcheId = $this->marcheDemande($request);

        $resultat = $this->service->suspendre(
            $fournisseur,
            $marcheId,
            UtilisateurConnecte::id($request),
            $request->validated(),
        );

        return response()->json([
            'suspension' => new SuspensionResource($resultat['suspension']),
            'etat_strikes' => $resultat['etat'],
        ], 201);
    }

    private function marcheDemande(Request $request): string
    {
        $role = UtilisateurConnecte::role($request);

        if ($role === 'responsable') {
            $marcheId = UtilisateurConnecte::marcheId($request);

            if ($marcheId === null) {
                abort(403, 'Le responsable n’est rattaché à aucun marché.');
            }

            return (string) $marcheId;
        }

        $donnees = $request->validate([
            'marche_id' => ['required', 'integer', 'min:1'],
        ]);

        return (string) $donnees['marche_id'];
    }
}
