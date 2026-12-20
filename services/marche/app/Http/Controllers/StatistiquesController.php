<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesMarche;
use App\Http\Requests\StatistiquesRequest;
use App\Models\Boutique;
use App\Models\Loyer;
use App\Models\Marche;
use App\Support\Statistiques;
use Illuminate\Http\JsonResponse;

/**
 * Statistiques d'un marché (GET /api/marche/marches/{marche}/statistiques).
 * Admin : tous les marchés ; responsable : uniquement le sien (403 sinon).
 *
 * Un loyer "impayé" est un loyer à payer ou en retard. Les loyers sont
 * rattachés à leur mois (colonne mois), pas à la date de paiement.
 */
class StatistiquesController extends Controller
{
    use AccesMarche;

    private const STATUTS_BOUTIQUE = ['occupee', 'libre'];

    public function index(StatistiquesRequest $request, Marche $marche): JsonResponse
    {
        if ($refus = $this->accesRefuse($request, (string) $marche->id)) {
            return $refus;
        }

        $stats = $request->statistiques();

        $loyers = Loyer::query()
            ->join('boutiques', 'boutiques.id', '=', 'loyers.boutique_id')
            ->where('boutiques.marche_id', $marche->id)
            ->where('loyers.mois', '>=', $stats->debut->toDateString())
            ->where('loyers.mois', '<', $stats->finExclusive->toDateString())
            ->groupBy('loyers.mois')
            ->selectRaw(Statistiques::sqlMois('loyers.mois').' AS mois_cle')
            ->selectRaw("SUM(loyers.statut = 'paye') AS nombre_payes")
            ->selectRaw("SUM(loyers.statut <> 'paye') AS nombre_impayes")
            ->selectRaw("SUM(CASE WHEN loyers.statut = 'paye' THEN loyers.montant ELSE 0 END) AS montant_payes")
            ->selectRaw("SUM(CASE WHEN loyers.statut <> 'paye' THEN loyers.montant ELSE 0 END) AS montant_impayes")
            ->get()
            ->keyBy('mois_cle');

        $boutiques = Boutique::query()
            ->where('marche_id', $marche->id)
            ->groupBy('statut')
            ->selectRaw('statut, COUNT(*) AS total')
            ->pluck('total', 'statut');

        $series = [
            'loyers_payes' => $stats->serieMensuelle($loyers->map->nombre_payes),
            'loyers_impayes' => $stats->serieMensuelle($loyers->map->nombre_impayes),
            'montant_loyers_payes' => $stats->serieMensuelle($loyers->map->montant_payes, 2),
            'montant_loyers_impayes' => $stats->serieMensuelle($loyers->map->montant_impayes, 2),
            'boutiques_par_statut' => Statistiques::serieCategories($boutiques, self::STATUTS_BOUTIQUE),
        ];

        return response()->json($stats->reponse($series, [
            'loyers_payes' => Statistiques::somme($series['loyers_payes']),
            'loyers_impayes' => Statistiques::somme($series['loyers_impayes']),
            'montant_loyers_payes' => Statistiques::somme($series['montant_loyers_payes'], 2),
            'montant_loyers_impayes' => Statistiques::somme($series['montant_loyers_impayes'], 2),
            'boutiques_occupees' => Statistiques::nombre($boutiques['occupee'] ?? 0),
            'boutiques_libres' => Statistiques::nombre($boutiques['libre'] ?? 0),
        ]));
    }
}
