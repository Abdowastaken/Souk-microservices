<?php

namespace App\Http\Controllers;

use App\Http\Requests\StatistiquesRequest;
use App\Models\LigneVente;
use App\Models\Stock;
use App\Models\Vente;
use App\Support\Statistiques;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;

/**
 * Statistiques du marchand connecté (GET /api/stock/statistiques).
 *
 * Seules les ventes confirmées comptent, rattachées au mois de confirmation
 * (confirmee_le). Les stocks en alerte suivent la règle de ServiceStocks :
 * quantite_kg <= seuil_alerte_kg (état actuel).
 */
class StatistiquesController extends Controller
{
    private const TOP_PRODUITS = 5;

    public function index(StatistiquesRequest $request): JsonResponse
    {
        $stats = $request->statistiques();
        $marchandId = UtilisateurConnecte::id($request);

        $moisConfirmation = Statistiques::sqlMois('ventes.confirmee_le');

        $ventes = Vente::query()
            ->where('ventes.marchand_id', $marchandId)
            ->where('ventes.statut', 'confirmee')
            ->where('ventes.confirmee_le', '>=', $stats->debut)
            ->where('ventes.confirmee_le', '<', $stats->finExclusive)
            ->groupByRaw($moisConfirmation)
            ->selectRaw("{$moisConfirmation} AS mois_cle, COUNT(*) AS nombre, SUM(ventes.total) AS montant")
            ->get()
            ->keyBy('mois_cle');

        $topProduits = LigneVente::query()
            ->join('ventes', 'ventes.id', '=', 'lignes_vente.vente_id')
            ->join('stocks', 'stocks.id', '=', 'lignes_vente.stock_id')
            ->where('ventes.marchand_id', $marchandId)
            ->where('ventes.statut', 'confirmee')
            ->where('ventes.confirmee_le', '>=', $stats->debut)
            ->where('ventes.confirmee_le', '<', $stats->finExclusive)
            ->groupBy('stocks.produit_id', 'stocks.produit_nom')
            ->selectRaw('stocks.produit_nom AS libelle, SUM(lignes_vente.quantite_kg) AS valeur')
            ->orderByDesc('valeur')
            ->orderBy('stocks.produit_nom')
            ->limit(self::TOP_PRODUITS)
            ->pluck('valeur', 'libelle');

        $enAlerte = Stock::query()
            ->where('marchand_id', $marchandId)
            ->whereColumn('quantite_kg', '<=', 'seuil_alerte_kg')
            ->orderBy('produit_nom')
            ->pluck('quantite_kg', 'produit_nom');

        $series = [
            'ventes_confirmees_par_mois' => $stats->serieMensuelle($ventes->map->nombre),
            'chiffre_affaires_par_mois' => $stats->serieMensuelle($ventes->map->montant, 2),
            'top_produits_vendus_kg' => Statistiques::serie($topProduits, 3),
            'stocks_en_alerte' => Statistiques::serie($enAlerte, 3),
        ];

        return response()->json($stats->reponse($series, [
            'ventes_confirmees' => Statistiques::somme($series['ventes_confirmees_par_mois']),
            'chiffre_affaires' => Statistiques::somme($series['chiffre_affaires_par_mois'], 2),
            'stocks_en_alerte' => count($series['stocks_en_alerte']),
        ]));
    }
}
