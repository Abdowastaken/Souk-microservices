<?php

namespace Tests\Feature;

use App\Events\CommandeClientEvenement;
use App\Models\Commande;
use App\Models\Panier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

/**
 * SOUK-36 / SOUK-37 / SOUK-39 : panier client, validation en commandes
 * (une par fournisseur), événements vers livraison et historique.
 */
class PanierClientTest extends TestCase
{
    use DatabaseTransactions;

    private function entetes(string $role = 'client', string $id = '50', ?string $marcheId = null): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    /**
     * @return array<string, mixed>
     */
    private function offre(string $id, string $fournisseurId, string $nom, string $prix, string $min = '1.000', string $dispo = '100.000', string $statut = 'active'): array
    {
        return [
            'id' => $id,
            'fournisseur_id' => $fournisseurId,
            'produit_id' => (string) (100 + (int) $id),
            'quantite_disponible_kg' => $dispo,
            'quantite_min_kg' => $min,
            'prix_kg' => $prix,
            'qualite' => 'premiere',
            'statut' => $statut,
            'produit' => ['id' => (string) (100 + (int) $id), 'nom' => $nom, 'categorie' => 'legume', 'actif' => true],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $offres
     */
    private function fauxCatalogue(array $offres): void
    {
        Http::fake([
            '*/interne/offres/lot' => function ($requete) use ($offres) {
                $demandees = array_map('strval', $requete['offre_ids'] ?? []);

                return Http::response([
                    'offres' => array_values(array_filter($offres, fn ($o) => in_array((string) $o['id'], $demandees, true))),
                ], 200);
            },
        ]);
    }

    private function catalogueStandard(): void
    {
        $this->fauxCatalogue([
            $this->offre('501', '7', 'Tomate', '10.00', '2.000'),
            $this->offre('502', '8', 'Courgette', '5.00'),
            $this->offre('503', '7', 'Poivron', '12.50'),
        ]);
    }

    private function remplirPanier(): void
    {
        $this->catalogueStandard();

        $this->withHeaders($this->entetes())->postJson('/api/commandes/panier/lignes', ['offre_id' => 501, 'quantite_kg' => 4])->assertCreated();
        $this->withHeaders($this->entetes())->postJson('/api/commandes/panier/lignes', ['offre_id' => 503, 'quantite_kg' => 2])->assertCreated();
        $this->withHeaders($this->entetes())->postJson('/api/commandes/panier/lignes', ['offre_id' => 502, 'quantite_kg' => 3])->assertCreated();
    }

    // ------------------------------------------------------------------
    // Panier (SOUK-36)
    // ------------------------------------------------------------------

    public function test_un_client_ajoute_une_offre_et_voit_le_total_calcule_par_le_catalogue(): void
    {
        $this->catalogueStandard();

        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/lignes', ['offre_id' => 501, 'quantite_kg' => 4])
            ->assertCreated()
            ->assertJsonPath('panier.nombre_articles', 1)
            ->assertJsonPath('panier.lignes.0.produit_nom', 'Tomate')
            ->assertJsonPath('panier.lignes.0.sous_total', '40.00')
            ->assertJsonPath('panier.total', '40.00');

        $this->withHeaders($this->entetes())
            ->getJson('/api/commandes/panier')
            ->assertOk()
            ->assertJsonPath('panier.total', '40.00');
    }

    public function test_ajouter_deux_fois_la_meme_offre_cumule_la_quantite(): void
    {
        $this->catalogueStandard();

        $this->withHeaders($this->entetes())->postJson('/api/commandes/panier/lignes', ['offre_id' => 501, 'quantite_kg' => 3])->assertCreated();
        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/lignes', ['offre_id' => 501, 'quantite_kg' => 2])
            ->assertCreated()
            ->assertJsonPath('panier.nombre_articles', 1)
            ->assertJsonPath('panier.lignes.0.quantite_kg', '5.000');
    }

    public function test_la_quantite_minimale_et_le_stock_sont_controles(): void
    {
        $this->catalogueStandard();

        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/lignes', ['offre_id' => 501, 'quantite_kg' => 1])
            ->assertStatus(422)
            ->assertJsonPath('code', 'quantite_minimum_non_atteinte');

        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/lignes', ['offre_id' => 502, 'quantite_kg' => 500])
            ->assertStatus(422)
            ->assertJsonPath('code', 'stock_insuffisant');
    }

    public function test_une_offre_inactive_ne_peut_pas_etre_ajoutee(): void
    {
        $this->fauxCatalogue([$this->offre('504', '9', 'Fraise', '30.00', '1.000', '50.000', 'epuisee')]);

        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/lignes', ['offre_id' => 504, 'quantite_kg' => 2])
            ->assertStatus(422)
            ->assertJsonPath('code', 'offre_indisponible');
    }

    public function test_le_panier_est_reserve_au_role_client(): void
    {
        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->getJson('/api/commandes/panier')
            ->assertForbidden()
            ->assertJsonPath('code', 'role_insuffisant');

        $this->getJson('/api/commandes/panier')->assertUnauthorized();
    }

    public function test_modifier_retirer_et_vider_le_panier(): void
    {
        $this->remplirPanier();

        $this->withHeaders($this->entetes())
            ->putJson('/api/commandes/panier/lignes/501', ['quantite_kg' => 10])
            ->assertOk()
            ->assertJsonPath('panier.lignes.0.quantite_kg', '10.000');

        $this->withHeaders($this->entetes())
            ->deleteJson('/api/commandes/panier/lignes/503')
            ->assertOk()
            ->assertJsonPath('panier.nombre_articles', 2);

        $this->withHeaders($this->entetes())
            ->putJson('/api/commandes/panier/lignes/999', ['quantite_kg' => 2])
            ->assertNotFound()
            ->assertJsonPath('code', 'ligne_panier_introuvable');

        $this->withHeaders($this->entetes())
            ->deleteJson('/api/commandes/panier')
            ->assertOk()
            ->assertJsonPath('panier.nombre_articles', 0);
    }

    public function test_deux_clients_ont_des_paniers_separes(): void
    {
        $this->catalogueStandard();

        $this->withHeaders($this->entetes('client', '50'))->postJson('/api/commandes/panier/lignes', ['offre_id' => 502, 'quantite_kg' => 3])->assertCreated();

        $this->withHeaders($this->entetes('client', '51'))
            ->getJson('/api/commandes/panier')
            ->assertOk()
            ->assertJsonPath('panier.nombre_articles', 0);
    }

    // ------------------------------------------------------------------
    // Validation du panier (SOUK-36) + événements (SOUK-37)
    // ------------------------------------------------------------------

    public function test_la_validation_cree_une_commande_par_fournisseur_et_vide_le_panier(): void
    {
        Event::fake([CommandeClientEvenement::class]);
        $this->remplirPanier();

        $reponse = $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/valider', [
                'mode_livraison' => 'livraison',
                'adresse' => '12 rue des Oliviers, Fès',
                'telephone_contact' => '0611223344',
                'date_souhaitee' => now()->addDay()->toDateString(),
            ])
            ->assertCreated();

        $reponse->assertJsonCount(2, 'commandes');

        $commandes = Commande::query()->where('client_id', '50')->orderBy('fournisseur_id')->get();

        $this->assertCount(2, $commandes);
        $this->assertNull($commandes[0]->marchand_id);
        $this->assertNull($commandes[0]->marche_id);

        // Fournisseur 7 : 4 kg de tomate à 10.00 + 2 kg de poivron à 12.50 = 65.00
        $this->assertSame('7', (string) $commandes[0]->fournisseur_id);
        $this->assertSame('65.00', (string) $commandes[0]->montant_total);
        $this->assertSame(2, $commandes[0]->lignes()->count());
        $this->assertSame('12 rue des Oliviers, Fès', $commandes[0]->adresse_livraison);

        // Fournisseur 8 : 3 kg de courgette à 5.00 = 15.00
        $this->assertSame('8', (string) $commandes[1]->fournisseur_id);
        $this->assertSame('15.00', (string) $commandes[1]->montant_total);

        $this->assertDatabaseHas('livraisons', [
            'commande_id' => $commandes[0]->id,
            'mode' => 'livraison',
            'adresse' => '12 rue des Oliviers, Fès',
            'statut' => 'planifiee',
        ]);

        $this->assertSame(0, Panier::query()->where('client_id', '50')->firstOrFail()->lignes()->count());

        Event::assertDispatchedTimes(CommandeClientEvenement::class, 2);
        Event::assertDispatched(
            CommandeClientEvenement::class,
            fn (CommandeClientEvenement $e) => $e->type() === 'commande.client.validee'
                && $e->payload()['client_id'] === '50'
                && $e->payload()['mode_livraison'] === 'livraison'
                && count($e->payload()['lignes']) >= 1,
        );
    }

    public function test_valider_un_panier_vide_est_refuse(): void
    {
        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/valider', [
                'mode_livraison' => 'retrait',
                'telephone_contact' => '0611223344',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'panier_vide');
    }

    public function test_la_livraison_exige_une_adresse_et_un_telephone(): void
    {
        $this->remplirPanier();

        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/valider', ['mode_livraison' => 'livraison', 'telephone_contact' => '0611223344'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/valider', ['mode_livraison' => 'retrait'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->assertSame(0, Commande::query()->where('client_id', '50')->count());
    }

    public function test_une_offre_devenue_indisponible_bloque_la_validation_sans_rien_creer(): void
    {
        $this->remplirPanier();

        $this->fauxCatalogue([
            $this->offre('501', '7', 'Tomate', '10.00', '2.000', '100.000', 'retiree'),
            $this->offre('502', '8', 'Courgette', '5.00'),
            $this->offre('503', '7', 'Poivron', '12.50'),
        ]);

        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/panier/valider', ['mode_livraison' => 'retrait', 'telephone_contact' => '0611223344'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'offre_indisponible');

        $this->assertSame(0, Commande::query()->where('client_id', '50')->count());
        $this->assertSame(3, Panier::query()->where('client_id', '50')->firstOrFail()->lignes()->count());
    }

    // ------------------------------------------------------------------
    // Cycle de vie d'une commande client
    // ------------------------------------------------------------------

    private function commandeClient(string $clientId = '50', string $statut = 'en_attente'): Commande
    {
        $commande = Commande::create([
            'marchand_id' => null,
            'client_id' => $clientId,
            'fournisseur_id' => '7',
            'marche_id' => null,
            'mode_livraison' => 'livraison',
            'adresse_livraison' => 'Rue 1, Fès',
            'telephone_contact' => '0611223344',
            'statut' => $statut,
            'statut_paiement' => 'non_paye',
            'montant_total' => '100.00',
        ]);

        $commande->lignes()->create([
            'offre_id' => '501',
            'produit_id' => '3',
            'produit_nom' => 'Tomate',
            'quantite_kg' => '10.000',
            'prix_kg' => '10.00',
        ]);

        $commande->livraison()->create(['mode' => 'livraison', 'adresse' => 'Rue 1, Fès', 'statut' => 'planifiee']);

        return $commande->fresh('lignes');
    }

    public function test_un_client_annule_sa_commande_en_attente_et_livraison_est_prevenue(): void
    {
        Event::fake([CommandeClientEvenement::class]);
        $commande = $this->commandeClient();

        $this->withHeaders($this->entetes())
            ->postJson('/api/commandes/'.$commande->id.'/annuler')
            ->assertOk()
            ->assertJsonPath('commande.statut', 'annulee');

        Event::assertDispatched(
            CommandeClientEvenement::class,
            fn (CommandeClientEvenement $e) => $e->type() === 'commande.client.annulee'
                && $e->payload()['commande_id'] === (string) $commande->id,
        );
    }

    public function test_un_client_ne_voit_ni_n_annule_la_commande_d_un_autre(): void
    {
        $commande = $this->commandeClient('51');

        $this->withHeaders($this->entetes('client', '50'))
            ->getJson('/api/commandes/'.$commande->id)
            ->assertForbidden()
            ->assertJsonPath('code', 'acces_refuse');

        $this->withHeaders($this->entetes('client', '50'))
            ->postJson('/api/commandes/'.$commande->id.'/annuler')
            ->assertForbidden()
            ->assertJsonPath('code', 'acces_refuse');
    }

    public function test_un_client_lit_le_detail_de_sa_commande(): void
    {
        $commande = $this->commandeClient();

        $this->withHeaders($this->entetes())
            ->getJson('/api/commandes/'.$commande->id)
            ->assertOk()
            ->assertJsonPath('commande.client_id', '50')
            ->assertJsonPath('commande.marchand_id', null)
            ->assertJsonPath('commande.livraison.statut', 'planifiee');
    }

    public function test_l_acceptation_d_une_commande_client_reserve_sans_marche_et_publie_l_evenement(): void
    {
        Event::fake([CommandeClientEvenement::class]);
        $commande = $this->commandeClient();

        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/*' => Http::response([
                'fournisseur' => ['id' => '7', 'utilisateur_id' => '20', 'statut_validation' => 'valide'],
            ]),
            '*/api/catalogue/reservations' => Http::response(['reservation' => ['id' => '1', 'statut' => 'reservee']], 201),
        ]);

        $this->withHeaders($this->entetes('fournisseur', '20'))
            ->postJson('/api/commandes/'.$commande->id.'/accepter')
            ->assertOk()
            ->assertJsonPath('commande.statut', 'acceptee');

        Http::assertSent(fn ($requete) => str_ends_with($requete->url(), '/api/catalogue/reservations')
            && $requete['marche_id'] === null);

        Event::assertDispatched(
            CommandeClientEvenement::class,
            fn (CommandeClientEvenement $e) => $e->type() === 'commande.client.acceptee',
        );
    }

    public function test_un_refus_fournisseur_publie_une_annulation_pour_livraison(): void
    {
        Event::fake([CommandeClientEvenement::class]);
        $commande = $this->commandeClient();

        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/*' => Http::response([
                'fournisseur' => ['id' => '7', 'utilisateur_id' => '20', 'statut_validation' => 'valide'],
            ]),
        ]);

        $this->withHeaders($this->entetes('fournisseur', '20'))
            ->postJson('/api/commandes/'.$commande->id.'/refuser')
            ->assertOk()
            ->assertJsonPath('commande.statut', 'refusee');

        Event::assertDispatched(
            CommandeClientEvenement::class,
            fn (CommandeClientEvenement $e) => $e->type() === 'commande.client.annulee'
                && $e->payload()['statut'] === 'refusee',
        );
    }

    public function test_les_commandes_marchand_ne_publient_aucun_evenement_client(): void
    {
        Event::fake([CommandeClientEvenement::class]);

        $commande = Commande::create([
            'marchand_id' => '10',
            'fournisseur_id' => '7',
            'marche_id' => '1',
            'mode_livraison' => 'retrait',
            'statut' => 'en_attente',
            'statut_paiement' => 'non_paye',
            'montant_total' => '50.00',
        ]);

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes/'.$commande->id.'/annuler')
            ->assertOk();

        Event::assertNotDispatched(CommandeClientEvenement::class);
    }

    // ------------------------------------------------------------------
    // Historique (SOUK-39)
    // ------------------------------------------------------------------

    public function test_l_historique_est_pagine_filtre_et_limite_au_client(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->commandeClient('50');
        }
        $this->commandeClient('50', 'livree');
        $this->commandeClient('51');

        $this->withHeaders($this->entetes())
            ->getJson('/api/commandes/mes-commandes?par_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'commandes')
            ->assertJsonPath('pagination.total', 4)
            ->assertJsonPath('pagination.pages', 2)
            ->assertJsonPath('resume.total', 4)
            ->assertJsonPath('resume.en_cours', 3)
            ->assertJsonPath('resume.livrees', 1);

        $this->withHeaders($this->entetes())
            ->getJson('/api/commandes/mes-commandes?statut=livree')
            ->assertOk()
            ->assertJsonCount(1, 'commandes')
            ->assertJsonPath('commandes.0.statut', 'livree');
    }

    public function test_l_historique_est_reserve_aux_clients(): void
    {
        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->getJson('/api/commandes/mes-commandes')
            ->assertForbidden();
    }
}
