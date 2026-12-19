<?php

namespace Tests\Feature;

use App\Messaging\TraitementEvenements;
use App\Models\Commande;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * SOUK-37 : synchronisation de l'avancement des commandes client à partir des
 * événements livraison.statut_modifie publiés par le service livraison.
 */
class LivraisonEvenementsTest extends TestCase
{
    use DatabaseTransactions;

    private function commande(?string $clientId, string $statut): Commande
    {
        $commande = Commande::create([
            'marchand_id' => $clientId === null ? '10' : null,
            'client_id' => $clientId,
            'fournisseur_id' => '7',
            'marche_id' => $clientId === null ? '1' : null,
            'mode_livraison' => 'livraison',
            'statut' => $statut,
            'statut_paiement' => 'non_paye',
            'montant_total' => '100.00',
        ]);

        $commande->livraison()->create(['mode' => 'livraison', 'statut' => 'planifiee']);

        return $commande;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function enveloppe(array $payload, ?string $id = null): array
    {
        return [
            'evenement_id' => $id ?? (string) Str::uuid(),
            'type' => 'livraison.statut_modifie',
            'survenu_le' => now()->toIso8601String(),
            'correlation_id' => (string) Str::uuid(),
            'payload' => $payload,
        ];
    }

    public function test_une_livraison_en_cours_met_la_commande_en_livraison(): void
    {
        $commande = $this->commande('50', 'acceptee');

        $resultat = app(TraitementEvenements::class)->traiter(
            $this->enveloppe(['commande_id' => (string) $commande->id, 'statut' => 'en_cours']),
        );

        $this->assertSame('traite', $resultat);
        $this->assertDatabaseHas('commandes', ['id' => $commande->id, 'statut' => 'en_livraison']);
        $this->assertDatabaseHas('livraisons', ['commande_id' => $commande->id, 'statut' => 'en_cours']);
    }

    public function test_une_livraison_terminee_marque_la_commande_livree_avec_la_date(): void
    {
        $commande = $this->commande('50', 'en_livraison');

        app(TraitementEvenements::class)->traiter(
            $this->enveloppe(['commande_id' => (string) $commande->id, 'statut' => 'terminee', 'date_reelle' => '2026-12-20']),
        );

        $this->assertDatabaseHas('commandes', ['id' => $commande->id, 'statut' => 'livree']);
        $this->assertDatabaseHas('livraisons', ['commande_id' => $commande->id, 'statut' => 'terminee', 'date_reelle' => '2026-12-20']);
    }

    public function test_un_evenement_rejoue_est_traite_une_seule_fois(): void
    {
        $commande = $this->commande('50', 'acceptee');
        $enveloppe = $this->enveloppe(['commande_id' => (string) $commande->id, 'statut' => 'en_cours'], (string) Str::uuid());

        $this->assertSame('traite', app(TraitementEvenements::class)->traiter($enveloppe));
        $this->assertSame('deja_traite', app(TraitementEvenements::class)->traiter($enveloppe));
    }

    public function test_une_commande_annulee_ou_marchand_n_est_jamais_modifiee(): void
    {
        $annulee = $this->commande('50', 'annulee');
        $marchand = $this->commande(null, 'acceptee');

        foreach ([$annulee, $marchand] as $commande) {
            $resultat = app(TraitementEvenements::class)->traiter(
                $this->enveloppe(['commande_id' => (string) $commande->id, 'statut' => 'terminee']),
            );

            $this->assertSame('ignore', $resultat);
        }

        $this->assertDatabaseHas('commandes', ['id' => $annulee->id, 'statut' => 'annulee']);
        $this->assertDatabaseHas('commandes', ['id' => $marchand->id, 'statut' => 'acceptee']);
    }

    public function test_un_evenement_invalide_est_rejete(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(TraitementEvenements::class)->traiter(['type' => 'livraison.statut_modifie', 'payload' => []]);
    }
}
