<?php

namespace Tests\Feature;

use App\Events\FournisseurSuspendu;
use App\Models\Commande;
use App\Models\Reclamation;
use App\Models\Strike;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class StrikesTest extends TestCase
{
    use DatabaseTransactions;

    private function entetes(string $role, string $id = '2', ?string $marcheId = '1'): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    private function fauxMarche(int $seuilAlerte = 1, int $seuilSuspension = 2): void
    {
        Http::fake([
            '*/api/marche/marches/*/regles' => Http::response([
                'marche_id' => '1',
                'tolerance_poids_pct' => '5.00',
                'seuil_alerte_strikes' => $seuilAlerte,
                'seuil_suspension_strikes' => $seuilSuspension,
                'duree_strike_mois' => 3,
                'statut' => 'actif',
            ]),
        ]);
    }

    private function commande(array $attributs = []): Commande
    {
        $commande = Commande::create(array_merge([
            'marchand_id' => '10',
            'fournisseur_id' => '7',
            'marche_id' => '1',
            'mode_livraison' => 'livraison',
            'statut' => 'litige',
            'statut_paiement' => 'non_paye',
            'montant_total' => '100.00',
        ], $attributs));

        $commande->lignes()->create([
            'offre_id' => '501',
            'produit_id' => '3',
            'produit_nom' => 'Tomate',
            'quantite_kg' => '10.000',
            'prix_kg' => '10.00',
            'quantite_recue_kg' => '8.000',
        ]);

        return $commande;
    }

    private function reclamation(Commande $commande, array $attributs = []): Reclamation
    {
        return Reclamation::create(array_merge([
            'commande_id' => $commande->id,
            'motif' => 'poids_manquant',
            'description' => 'Écart constaté.',
            'poids_attendu_kg' => '10.000',
            'poids_recu_kg' => '8.000',
            'ecart_pct' => '20.00',
            'statut' => 'ouverte',
        ], $attributs));
    }

    public function test_l_arbitrage_valide_cree_un_strike_avec_la_duree_du_marche(): void
    {
        $this->fauxMarche();

        $commande = $this->commande();
        $reclamation = $this->reclamation($commande);

        $this->withHeaders($this->entetes('responsable', '2', '1'))
            ->postJson('/api/commandes/reclamations/'.$reclamation->id.'/arbitrer', [
                'decision' => 'validee',
            ])
            ->assertOk()
            ->assertJsonPath('reclamation.statut', 'validee')
            ->assertJsonPath('etat_strikes.strikes_actifs', 1)
            ->assertJsonPath('etat_strikes.alerte', true)
            ->assertJsonPath('etat_strikes.suspension_possible', false);

        $strike = Strike::query()->where('reclamation_id', $reclamation->id)->firstOrFail();

        $this->assertSame(Carbon::today()->toDateString(), $strike->date_strike->format('Y-m-d'));
        $this->assertSame(
            Carbon::today()->addMonthsNoOverflow(3)->toDateString(),
            $strike->date_expiration->format('Y-m-d'),
        );
    }

    public function test_un_ecart_sous_la_tolerance_ne_genere_pas_de_strike(): void
    {
        $this->fauxMarche();

        $commande = $this->commande();
        $reclamation = $this->reclamation($commande, ['ecart_pct' => '2.00']);

        $this->withHeaders($this->entetes('responsable', '2', '1'))
            ->postJson('/api/commandes/reclamations/'.$reclamation->id.'/arbitrer', [
                'decision' => 'validee',
            ])
            ->assertOk()
            ->assertJsonPath('strike', null);

        $this->assertSame(0, Strike::query()->where('reclamation_id', $reclamation->id)->count());
    }

    public function test_un_defaut_de_qualite_valide_genere_un_strike_meme_sans_ecart_de_poids(): void
    {
        $this->fauxMarche();

        $commande = $this->commande();
        $reclamation = $this->reclamation($commande, [
            'motif' => 'qualite',
            'ecart_pct' => '0.00',
            'poids_recu_kg' => '10.000',
        ]);

        $this->withHeaders($this->entetes('responsable', '2', '1'))
            ->postJson('/api/commandes/reclamations/'.$reclamation->id.'/arbitrer', [
                'decision' => 'validee',
            ])
            ->assertOk();

        $this->assertSame(1, Strike::query()->where('reclamation_id', $reclamation->id)->count());
    }

    public function test_au_plus_un_strike_par_commande(): void
    {
        $this->fauxMarche();

        $commande = $this->commande();
        $premiere = $this->reclamation($commande, ['ecart_pct' => '20.00']);
        $seconde = $this->reclamation($commande, [
            'motif' => 'qualite',
            'poids_recu_kg' => '10.000',
            'ecart_pct' => '0.00',
        ]);

        $this->withHeaders($this->entetes('responsable', '2', '1'))
            ->postJson('/api/commandes/reclamations/'.$premiere->id.'/arbitrer', ['decision' => 'validee'])
            ->assertOk();

        $this->withHeaders($this->entetes('responsable', '2', '1'))
            ->postJson('/api/commandes/reclamations/'.$seconde->id.'/arbitrer', ['decision' => 'validee'])
            ->assertOk()
            ->assertJsonPath('strike', null);

        $this->assertSame(1, Strike::query()
            ->whereHas('reclamation', fn ($requete) => $requete->where('commande_id', $commande->id))
            ->count());
    }

    public function test_la_suspension_est_refusee_sous_le_seuil(): void
    {
        $this->fauxMarche(seuilAlerte: 1, seuilSuspension: 2);

        $commande = $this->commande();
        $this->reclamation($commande);
        Strike::create([
            'fournisseur_id' => '7',
            'marche_id' => '1',
            'reclamation_id' => $this->reclamation($commande)->id,
            'date_strike' => Carbon::today()->toDateString(),
            'date_expiration' => Carbon::today()->addMonth()->toDateString(),
            'statut' => 'actif',
        ]);

        $this->withHeaders($this->entetes('responsable', '2', '1'))
            ->postJson('/api/commandes/fournisseurs/7/suspendre', ['motif' => 'Trop de litiges'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'seuil_suspension_non_atteint');
    }

    public function test_la_suspension_au_seuil_publie_fournisseur_suspendu(): void
    {
        Event::fake([FournisseurSuspendu::class]);

        Http::fake([
            '*/api/marche/marches/*/regles' => Http::response([
                'marche_id' => '1',
                'tolerance_poids_pct' => '5.00',
                'seuil_alerte_strikes' => 1,
                'seuil_suspension_strikes' => 2,
                'duree_strike_mois' => 3,
                'statut' => 'actif',
            ]),
            '*/interne/fournisseurs/7' => Http::response([
                'fournisseur' => ['id' => '7', 'utilisateur_id' => '20', 'statut_validation' => 'valide'],
            ]),
        ]);

        foreach ([[1, '2026-01-01'], [2, '2026-02-01']] as [$index, $date]) {
            $commande = $this->commande();
            $reclamation = $this->reclamation($commande);

            Strike::create([
                'fournisseur_id' => '7',
                'marche_id' => '1',
                'reclamation_id' => $reclamation->id,
                'date_strike' => $date,
                'date_expiration' => Carbon::today()->addYear()->toDateString(),
                'statut' => 'actif',
            ]);
        }

        $this->withHeaders($this->entetes('responsable', '2', '1'))
            ->postJson('/api/commandes/fournisseurs/7/suspendre', ['motif' => 'Trop de litiges'])
            ->assertCreated()
            ->assertJsonPath('suspension.statut', 'en_cours')
            ->assertJsonPath('etat_strikes.suspension_en_cours', true);

        $this->assertDatabaseHas('suspensions', [
            'fournisseur_id' => '7',
            'marche_id' => '1',
            'statut' => 'en_cours',
        ]);

        Event::assertDispatched(FournisseurSuspendu::class, function (FournisseurSuspendu $evenement) {
            return $evenement->fournisseurId === '7'
                && $evenement->utilisateurId === '20'
                && $evenement->marcheId === '1';
        });
    }

    public function test_un_fournisseur_lit_ses_propres_strikes(): void
    {
        Http::fake([
            '*/api/marche/marches/*/regles' => Http::response([
                'marche_id' => '1',
                'tolerance_poids_pct' => '5.00',
                'seuil_alerte_strikes' => 1,
                'seuil_suspension_strikes' => 2,
                'duree_strike_mois' => 3,
                'statut' => 'actif',
            ]),
            '*/interne/fournisseurs/par-utilisateur/20' => Http::response([
                'fournisseur' => ['id' => '7', 'utilisateur_id' => '20', 'statut_validation' => 'valide'],
            ]),
        ]);

        $commande = $this->commande();
        Strike::create([
            'fournisseur_id' => '7',
            'marche_id' => '1',
            'reclamation_id' => $this->reclamation($commande)->id,
            'date_strike' => Carbon::today()->toDateString(),
            'date_expiration' => Carbon::today()->addMonth()->toDateString(),
            'statut' => 'actif',
        ]);

        $this->withHeaders($this->entetes('fournisseur', '20', null))
            ->getJson('/api/commandes/fournisseurs/7/strikes?marche_id=1')
            ->assertOk()
            ->assertJsonPath('etat.fournisseur_id', '7')
            ->assertJsonPath('etat.strikes_actifs', 1)
            ->assertJsonPath('etat.alerte', true);
    }

    public function test_un_fournisseur_ne_lit_pas_les_strikes_d_un_autre(): void
    {
        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/20' => Http::response([
                'fournisseur' => ['id' => '7', 'utilisateur_id' => '20', 'statut_validation' => 'valide'],
            ]),
        ]);

        $this->withHeaders($this->entetes('fournisseur', '20', null))
            ->getJson('/api/commandes/fournisseurs/9/strikes?marche_id=1')
            ->assertStatus(403)
            ->assertJsonPath('code', 'acces_refuse');
    }

    public function test_un_responsable_ne_peut_pas_arbitrer_le_marche_d_un_autre(): void
    {
        $this->fauxMarche();

        $commande = $this->commande(['marche_id' => '2']);
        $reclamation = $this->reclamation($commande);

        $this->withHeaders($this->entetes('responsable', '2', '1'))
            ->postJson('/api/commandes/reclamations/'.$reclamation->id.'/arbitrer', ['decision' => 'validee'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'acces_refuse');
    }
}
