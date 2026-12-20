<?php

namespace App\Http\Controllers;

use App\Http\Requests\StatistiquesRequest;
use App\Models\Offre;
use App\Services\ServiceOffres;
use App\Support\Statistiques;
use App\Support\UtilisateurConnecte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Statistiques du catalogue (GET /api/catalogue/statistiques).
 *
 * - admin, responsable : toutes les offres ;
 * - fournisseur : uniquement ses offres (profil résolu via auth-users).
 *
 * offres_actives_par_categorie et prix_moyen_par_produit décrivent l'état
 * actuel ; offres_publiees_par_mois couvre la période demandée.
 */
class StatistiquesController extends Controller
{
    private const CATEGORIES = ['legume', 'fruit', 'autre'];

    public function __construct(private readonly ServiceOffres $serviceOffres) {}

    public function index(StatistiquesRequest $request): JsonResponse
    {
        $stats = $request->statistiques();

        $fournisseurId = UtilisateurConnecte::role($request) === 'fournisseur'
            ? (string) $this->serviceOffres->fournisseurDuCompte(UtilisateurConnecte::id($request))['id']
            : null;

        $offres = fn (): Builder => Offre::query()
            ->when($fournisseurId, fn ($q, $id) => $q->where('offres.fournisseur_id', $id));

        $parCategorie = $offres()
            ->join('produits', 'produits.id', '=', 'offres.produit_id')
            ->where('offres.statut', 'active')
            ->groupBy('produits.categorie')
            ->selectRaw('produits.categorie AS libelle, COUNT(*) AS valeur')
            ->pluck('valeur', 'libelle');

        $prixMoyen = $offres()
            ->join('produits', 'produits.id', '=', 'offres.produit_id')
            ->where('offres.statut', 'active')
            ->groupBy('produits.id', 'produits.nom')
            ->selectRaw('produits.nom AS libelle, AVG(offres.prix_kg) AS valeur')
            ->orderBy('produits.nom')
            ->pluck('valeur', 'libelle');

        $moisPublication = Statistiques::sqlMois('offres.date_publication');

        $publiees = $offres()
            ->where('offres.date_publication', '>=', $stats->debut)
            ->where('offres.date_publication', '<', $stats->finExclusive)
            ->groupByRaw($moisPublication)
            ->selectRaw("{$moisPublication} AS libelle, COUNT(*) AS valeur")
            ->pluck('valeur', 'libelle');

        $series = [
            'offres_actives_par_categorie' => Statistiques::serieCategories($parCategorie, self::CATEGORIES),
            'prix_moyen_par_produit' => Statistiques::serie($prixMoyen, 2),
            'offres_publiees_par_mois' => $stats->serieMensuelle($publiees),
        ];

        return response()->json($stats->reponse($series, [
            'offres_actives' => Statistiques::somme($series['offres_actives_par_categorie']),
            'produits_proposes' => count($series['prix_moyen_par_produit']),
            'offres_publiees' => Statistiques::somme($series['offres_publiees_par_mois']),
        ]));
    }
}
