<?php

namespace App\Http\Controllers;

use App\Http\Requests\StatistiquesRequest;
use App\Models\Fournisseur;
use App\Models\Livreur;
use App\Models\Utilisateur;
use App\Support\Statistiques;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques d'administration (GET /api/auth/admin/statistiques, admin).
 *
 * inscriptions_par_mois couvre la période demandée ; les autres séries
 * décrivent l'état actuel. Les clients sont comptés depuis la vue anonymisée
 * v_clients_analyse (clients ayant donné leur consentement uniquement).
 */
class AdminStatistiquesController extends Controller
{
    public const ROLES = ['admin', 'responsable', 'marchand', 'fournisseur', 'client', 'livreur'];

    public const TRANCHES_AGE = ['<18', '18-25', '26-35', '36-45', '46-60', '60+'];

    private const NON_RENSEIGNE = 'Non renseignée';

    public function index(StatistiquesRequest $request): JsonResponse
    {
        $stats = $request->statistiques();

        $parRole = Utilisateur::query()
            ->groupBy('role')
            ->selectRaw('role AS libelle, COUNT(*) AS valeur')
            ->pluck('valeur', 'libelle');

        $moisInscription = Statistiques::sqlMois('created_at');

        $inscriptions = Utilisateur::query()
            ->where('created_at', '>=', $stats->debut)
            ->where('created_at', '<', $stats->finExclusive)
            ->groupByRaw($moisInscription)
            ->selectRaw("{$moisInscription} AS libelle, COUNT(*) AS valeur")
            ->pluck('valeur', 'libelle');

        $enAttente = [
            'fournisseurs' => Fournisseur::where('statut_validation', 'en_attente')->count(),
            'livreurs' => Livreur::where('statut_validation', 'en_attente')->count(),
        ];

        $ville = "COALESCE(NULLIF(ville, ''), '".self::NON_RENSEIGNE."')";

        $parVille = DB::table('v_clients_analyse')
            ->groupByRaw($ville)
            ->selectRaw("{$ville} AS libelle, COUNT(*) AS valeur")
            ->orderByDesc('valeur')
            ->orderBy('libelle')
            ->pluck('valeur', 'libelle');

        $parTranche = DB::table('v_clients_analyse')
            ->groupBy('tranche_age')
            ->selectRaw('tranche_age, COUNT(*) AS valeur')
            ->pluck('valeur', 'tranche_age');

        // Âge inconnu : affiché seulement s'il existe (date_naissance absente).
        $tranches = self::TRANCHES_AGE;
        $inconnus = $parTranche[''] ?? 0;

        if ($inconnus > 0) {
            $tranches[] = self::NON_RENSEIGNE;
            $parTranche[self::NON_RENSEIGNE] = $inconnus;
        }

        $series = [
            'utilisateurs_par_role' => Statistiques::serieCategories($parRole, self::ROLES),
            'inscriptions_par_mois' => $stats->serieMensuelle($inscriptions),
            'validations_en_attente' => Statistiques::serieCategories($enAttente, array_keys($enAttente)),
            'clients_par_ville' => Statistiques::serie($parVille),
            'clients_par_tranche_age' => Statistiques::serieCategories($parTranche, $tranches),
        ];

        return response()->json($stats->reponse($series, [
            'utilisateurs' => Statistiques::somme($series['utilisateurs_par_role']),
            'inscriptions' => Statistiques::somme($series['inscriptions_par_mois']),
            'fournisseurs_en_attente' => $enAttente['fournisseurs'],
            'livreurs_en_attente' => $enAttente['livreurs'],
            'clients_analyses' => Statistiques::somme($series['clients_par_ville']),
        ]));
    }
}
