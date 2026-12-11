<?php

namespace App\Services;

use App\Events\FournisseurSuspendu;
use App\Exceptions\ConflitMetier;
use App\Models\Commande;
use App\Models\Reclamation;
use App\Models\Strike;
use App\Models\Suspension;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Réclamations, strikes et suspensions.
 *
 * Règles :
 * - le fournisseur accepte ou conteste une réclamation ;
 * - le responsable du marché arbitre (validee / rejetee) ;
 * - une réclamation validée avec un écart supérieur à la tolérance du marché,
 *   ou un défaut de qualité confirmé, génère au plus un strike par commande ;
 * - les strikes actifs non expirés sont comptés par (fournisseur, marché) ;
 *   l'alerte et la suspension du fournisseur dépendent des seuils du marché.
 */
class ServiceReclamations
{
    public function __construct(
        private readonly ClientMarche $marche,
        private readonly ClientAuthUsers $authUsers,
    ) {}

    public function repondre(Reclamation $reclamation, string $decision, string $reponse): Reclamation
    {
        if (! in_array($reclamation->statut, ['ouverte', 'contestee'], true)) {
            throw new ConflitMetier(
                'Cette réclamation a déjà été traitée (statut : '.$reclamation->statut.').',
                'reclamation_deja_traitee',
                409,
            );
        }

        $reclamation->update([
            'statut' => $decision === 'conteste' ? 'contestee' : 'ouverte',
            'reponse_fournisseur' => $reponse,
        ]);

        return $reclamation->fresh();
    }

    /**
     * @return array{reclamation: Reclamation, strike: Strike|null, etat: array<string, mixed>}
     */
    public function arbitrer(Reclamation $reclamation, string $decision, string $traiteePar): array
    {
        if (! in_array($reclamation->statut, ['ouverte', 'contestee'], true)) {
            throw new ConflitMetier(
                'Cette réclamation a déjà été arbitrée (statut : '.$reclamation->statut.').',
                'reclamation_deja_traitee',
                409,
            );
        }

        /** @var Commande $commande */
        $commande = $reclamation->commande;
        $regles = $this->marche->regles((string) $commande->marche_id);

        $strike = DB::transaction(function () use ($reclamation, $decision, $traiteePar, $commande, $regles) {
            $reclamation->update([
                'statut' => $decision,
                'traitee_par' => $traiteePar,
            ]);

            if ($decision !== 'validee') {
                return null;
            }

            return $this->creerStrikeSiNecessaire($reclamation, $commande, $regles);
        });

        return [
            'reclamation' => $reclamation->fresh('strike'),
            'strike' => $strike,
            'etat' => $this->etatStrikes((string) $commande->fournisseur_id, (string) $commande->marche_id, $regles),
        ];
    }

    /**
     * @param  array{tolerance_poids_pct: string, seuil_alerte_strikes: int, seuil_suspension_strikes: int, duree_strike_mois: int, statut: string}  $regles
     */
    private function creerStrikeSiNecessaire(Reclamation $reclamation, Commande $commande, array $regles): ?Strike
    {
        $ecart = (string) ($reclamation->ecart_pct ?? '0.00');
        $tolerance = (string) ($regles['tolerance_poids_pct'] ?? '0.00');

        $depasseTolerance = bccomp($ecart, $tolerance, 2) > 0;
        $defautQualite = $reclamation->motif === 'qualite';

        if (! $depasseTolerance && ! $defautQualite) {
            return null;
        }

        // Au plus un strike par commande, quel que soit le nombre de lignes
        // litigieuses. La contrainte unique porte sur reclamation_id.
        $existeDeja = Strike::query()
            ->whereHas('reclamation', fn ($requete) => $requete->where('commande_id', $commande->id))
            ->exists();

        if ($existeDeja) {
            return null;
        }

        $dateStrike = Carbon::today();
        $dureeMois = max(1, (int) ($regles['duree_strike_mois'] ?? 1));

        return Strike::create([
            'fournisseur_id' => (string) $commande->fournisseur_id,
            'marche_id' => (string) $commande->marche_id,
            'reclamation_id' => (string) $reclamation->id,
            'date_strike' => $dateStrike->toDateString(),
            'date_expiration' => $dateStrike->copy()->addMonthsNoOverflow($dureeMois)->toDateString(),
            'statut' => 'actif',
        ]);
    }

    /**
     * @return array{fournisseur_id: string, marche_id: string, strikes_actifs: int, seuil_alerte_strikes: int, seuil_suspension_strikes: int, alerte: bool, suspension_possible: bool, suspension_en_cours: bool}
     */
    public function etatStrikes(string $fournisseurId, string $marcheId, ?array $regles = null): array
    {
        $regles ??= $this->marche->regles($marcheId);

        $actifs = $this->compterStrikesActifs($fournisseurId, $marcheId);
        $seuilAlerte = (int) ($regles['seuil_alerte_strikes'] ?? 3);
        $seuilSuspension = (int) ($regles['seuil_suspension_strikes'] ?? 5);

        $suspensionEnCours = Suspension::query()
            ->where('fournisseur_id', $fournisseurId)
            ->where('marche_id', $marcheId)
            ->where('statut', 'en_cours')
            ->exists();

        return [
            'fournisseur_id' => $fournisseurId,
            'marche_id' => $marcheId,
            'strikes_actifs' => $actifs,
            'seuil_alerte_strikes' => $seuilAlerte,
            'seuil_suspension_strikes' => $seuilSuspension,
            'alerte' => $actifs >= $seuilAlerte,
            'suspension_possible' => $actifs >= $seuilSuspension,
            'suspension_en_cours' => $suspensionEnCours,
        ];
    }

    public function compterStrikesActifs(string $fournisseurId, string $marcheId): int
    {
        return Strike::query()
            ->where('fournisseur_id', $fournisseurId)
            ->where('marche_id', $marcheId)
            ->where('statut', 'actif')
            ->whereDate('date_expiration', '>=', Carbon::today()->toDateString())
            ->count();
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array{suspension: Suspension, etat: array<string, mixed>}
     */
    public function suspendre(string $fournisseurId, string $marcheId, string $decidePar, array $donnees): array
    {
        $regles = $this->marche->regles($marcheId);
        $etat = $this->etatStrikes($fournisseurId, $marcheId, $regles);

        if (! $etat['suspension_possible']) {
            throw new ConflitMetier(
                'Le seuil de suspension n’est pas atteint ('.$etat['strikes_actifs'].' strike(s) actif(s) sur '
                .$etat['seuil_suspension_strikes'].' requis).',
                'seuil_suspension_non_atteint',
                422,
            );
        }

        if ($etat['suspension_en_cours']) {
            throw new ConflitMetier(
                'Ce fournisseur est déjà suspendu sur ce marché.',
                'fournisseur_deja_suspendu',
                409,
            );
        }

        $profil = $this->authUsers->fournisseur($fournisseurId);

        if ($profil === null) {
            throw new ConflitMetier('Fournisseur introuvable.', 'fournisseur_introuvable', 404);
        }

        $suspension = Suspension::create([
            'fournisseur_id' => $fournisseurId,
            'marche_id' => $marcheId,
            'decide_par' => $decidePar,
            'motif' => $donnees['motif'],
            'date_debut' => now(),
            'date_fin' => $donnees['date_fin'] ?? null,
            'statut' => 'en_cours',
        ]);

        event(new FournisseurSuspendu(
            $fournisseurId,
            (string) $profil['utilisateur_id'],
            $marcheId,
            (string) $donnees['motif'],
        ));

        return [
            'suspension' => $suspension,
            'etat' => $this->etatStrikes($fournisseurId, $marcheId, $regles),
        ];
    }
}
