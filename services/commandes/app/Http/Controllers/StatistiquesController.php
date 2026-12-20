<?php

namespace App\Http\Controllers;

use App\Exceptions\ConflitMetier;
use App\Http\Controllers\Concerns\AccesCommande;
use App\Http\Requests\StatistiquesRequest;
use App\Models\Commande;
use App\Models\Reclamation;
use App\Models\Strike;
use App\Support\Statistiques;
use App\Support\UtilisateurConnecte;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Statistiques des commandes (GET /api/commandes/statistiques), avec le même
 * périmètre que CommandeController::index :
 *  - admin : toutes les commandes ;
 *  - responsable : les commandes de son marché ;
 *  - fournisseur : les commandes de son profil fournisseur ;
 *  - marchand : ses propres commandes.
 *
 * Commandes et réclamations sont comptées sur la période (date de création).
 * montant_par_mois exclut les commandes refusées et annulées. Les strikes
 * actifs (non annulés, non expirés) décrivent l'état actuel.
 */
class StatistiquesController extends Controller
{
    use AccesCommande;

    public const STATUTS_COMMANDE = [
        'en_attente', 'acceptee', 'refusee', 'en_preparation', 'en_livraison',
        'prete_a_recuperer', 'livree', 'receptionnee', 'litige', 'annulee',
    ];

    public const STATUTS_RECLAMATION = ['ouverte', 'contestee', 'validee', 'rejetee'];

    private const STATUTS_SANS_MONTANT = ['refusee', 'annulee'];

    public function index(StatistiquesRequest $request): JsonResponse
    {
        $stats = $request->statistiques();
        $perimetre = $this->perimetre($request);

        $commandes = fn (): Builder => $perimetre(Commande::query())
            ->where('commandes.created_at', '>=', $stats->debut)
            ->where('commandes.created_at', '<', $stats->finExclusive);

        $parStatut = $commandes()
            ->groupBy('commandes.statut')
            ->selectRaw('commandes.statut AS libelle, COUNT(*) AS valeur')
            ->pluck('valeur', 'libelle');

        $moisCreation = Statistiques::sqlMois('commandes.created_at');

        $montants = $commandes()
            ->whereNotIn('commandes.statut', self::STATUTS_SANS_MONTANT)
            ->groupByRaw($moisCreation)
            ->selectRaw("{$moisCreation} AS libelle, SUM(commandes.montant_total) AS valeur")
            ->pluck('valeur', 'libelle');

        $reclamations = $perimetre(
            Reclamation::query()->join('commandes', 'commandes.id', '=', 'reclamations.commande_id'),
        )
            ->where('reclamations.created_at', '>=', $stats->debut)
            ->where('reclamations.created_at', '<', $stats->finExclusive)
            ->groupBy('reclamations.statut')
            ->selectRaw('reclamations.statut AS libelle, COUNT(*) AS valeur')
            ->pluck('valeur', 'libelle');

        $strikes = $this->strikesActifs($request)
            ->groupBy('strikes.fournisseur_id')
            ->selectRaw('strikes.fournisseur_id, COUNT(*) AS valeur')
            ->orderByDesc('valeur')
            ->orderBy('strikes.fournisseur_id')
            ->pluck('valeur', 'strikes.fournisseur_id')
            ->mapWithKeys(fn ($valeur, $fournisseurId) => ['Fournisseur #'.$fournisseurId => $valeur]);

        $series = [
            'commandes_par_statut' => Statistiques::serieCategories($parStatut, self::STATUTS_COMMANDE),
            'montant_par_mois' => $stats->serieMensuelle($montants, 2),
            'reclamations_par_statut' => Statistiques::serieCategories($reclamations, self::STATUTS_RECLAMATION),
            'strikes_actifs_par_fournisseur' => Statistiques::serie($strikes),
        ];

        return response()->json($stats->reponse($series, [
            'commandes' => Statistiques::somme($series['commandes_par_statut']),
            'montant_total' => Statistiques::somme($series['montant_par_mois'], 2),
            'reclamations' => Statistiques::somme($series['reclamations_par_statut']),
            'strikes_actifs' => Statistiques::somme($series['strikes_actifs_par_fournisseur']),
        ]));
    }

    /**
     * Filtre de périmètre appliqué à une requête qui porte (ou joint) la table
     * commandes.
     *
     * @return callable(Builder): Builder
     */
    private function perimetre(Request $request): callable
    {
        $role = UtilisateurConnecte::role($request);

        return match ($role) {
            'admin' => fn (Builder $q) => $q,
            'marchand' => fn (Builder $q) => $q->where('commandes.marchand_id', UtilisateurConnecte::id($request)),
            'fournisseur' => (function () use ($request) {
                $fournisseurId = $this->fournisseurDuJeton($request);

                return fn (Builder $q) => $q->where('commandes.fournisseur_id', $fournisseurId);
            })(),
            'responsable' => (function () use ($request) {
                $marcheId = UtilisateurConnecte::marcheId($request);

                if ($marcheId === null) {
                    throw new ConflitMetier('Le responsable n’est rattaché à aucun marché.', 'marche_manquant', 403);
                }

                return fn (Builder $q) => $q->where('commandes.marche_id', $marcheId);
            })(),
            default => throw new ConflitMetier('Rôle insuffisant.', 'role_insuffisant', 403),
        };
    }

    /**
     * Strikes actifs du périmètre. Un marchand voit les strikes issus des
     * réclamations sur ses propres commandes.
     */
    private function strikesActifs(Request $request): Builder
    {
        $requete = Strike::query()
            ->where('strikes.statut', 'actif')
            // Colonne DATE : comparaison directe, sans DATE() qui empêcherait l'index.
            ->where('strikes.date_expiration', '>=', Carbon::today()->toDateString());

        return match (UtilisateurConnecte::role($request)) {
            'admin' => $requete,
            'responsable' => $requete->where('strikes.marche_id', (string) UtilisateurConnecte::marcheId($request)),
            'fournisseur' => $requete->where('strikes.fournisseur_id', $this->fournisseurDuJeton($request)),
            'marchand' => $requete
                ->join('reclamations', 'reclamations.id', '=', 'strikes.reclamation_id')
                ->join('commandes', 'commandes.id', '=', 'reclamations.commande_id')
                ->where('commandes.marchand_id', UtilisateurConnecte::id($request)),
            default => throw new ConflitMetier('Rôle insuffisant.', 'role_insuffisant', 403),
        };
    }
}
