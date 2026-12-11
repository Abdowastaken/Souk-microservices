<?php

namespace Tests\Feature;

use App\Events\CommandeReceptionnee;
use App\Models\Commande;
use App\Models\Reclamation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class CommandesTest extends TestCase
{
    use DatabaseTransactions;

    private function entetes(string $role, string $id = '10', ?string $marcheId = null): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    private function fauxFournisseur(string $fournisseurId = '7', string $statut = 'valide'): void
    {
        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/*' => Http::response([
                'fournisseur' => [
                    'id' => $fournisseurId,
                    'utilisateur_id' => '20',
                    'type' => 'ferme',
                    'ville' => 'Berkane',
                    'statut_validation' => $statut,
                ],
            ]),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lignes
     */
    private function commande(array $attributs = [], array $lignes = []): Commande
    {
        $commande = Commande::create(array_merge([
            'marchand_id' => '10',
            'fournisseur_id' => '7',
            'marche_id' => '1',
            'mode_livraison' => 'livraison',
            'statut' => 'en_attente',
            'statut_paiement' => 'non_paye',
            'montant_total' => '100.00',
        ], $attributs));

        if ($lignes === []) {
            $lignes = [[
                'offre_id' => '501',
                'produit_id' => '3',
                'produit_nom' => 'Tomate',
                'quantite_kg' => '10.000',
                'prix_kg' => '10.00',
            ]];
        }

        foreach ($lignes as $ligne) {
            $commande->lignes()->create(array_merge([
                'offre_id' => '501',
                'produit_id' => '3',
                'produit_nom' => 'Tomate',
                'quantite_kg' => '10.000',
                'prix_kg' => '10.00',
            ], $ligne));
        }

        $commande->livraison()->create([
            'mode' => $commande->mode_livraison,
            'statut' => 'planifiee',
        ]);

        return $commande->fresh('lignes');
    }

    public function test_un_marchand_cree_une_commande_avec_les_donnees_catalogue_copiees(): void
    {
        Http::fake([
            '*/interne/offres/lot' => Http::response([
                'offres' => [[
                    'id' => '501',
                    'fournisseur_id' => '7',
                    'produit_id' => '3',
                    'quantite_disponible_kg' => '100.000',
                    'quantite_min_kg' => '1.000',
                    'prix_kg' => '10.00',
                    'qualite' => 'premiere',
                    'statut' => 'active',
                    'produit' => ['id' => '3', 'nom' => 'Tomate', 'categorie' => 'legume', 'actif' => true],
                ]],
            ], 200),
        ]);

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes', [
                'mode_livraison' => 'livraison',
                'date_souhaitee' => now()->addDay()->toDateString(),
                'adresse' => 'Marché central',
                'lignes' => [
                    ['offre_id' => 501, 'quantite_kg' => 20],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('commande.statut', 'en_attente')
            ->assertJsonPath('commande.fournisseur_id', '7')
            ->assertJsonPath('commande.marche_id', '1')
            ->assertJsonPath('commande.montant_total', '200.00')
            ->assertJsonPath('commande.lignes.0.produit_nom', 'Tomate');

        $commande = Commande::query()->where('marchand_id', '10')->latest('id')->firstOrFail();
        $ligne = $commande->lignes()->firstOrFail();

        $this->assertSame('Tomate', $ligne->produit_nom);
        $this->assertSame('10.00', (string) $ligne->prix_kg);
        $this->assertSame('20.000', (string) $ligne->quantite_kg);
        $this->assertDatabaseHas('livraisons', ['commande_id' => $commande->id, 'mode' => 'livraison']);
    }

    public function test_une_commande_ne_peut_pas_melanger_deux_fournisseurs(): void
    {
        Http::fake([
            '*/interne/offres/lot' => Http::response([
                'offres' => [
                    [
                        'id' => '501',
                        'fournisseur_id' => '7',
                        'produit_id' => '3',
                        'quantite_disponible_kg' => '100.000',
                        'quantite_min_kg' => '1.000',
                        'prix_kg' => '10.00',
                        'statut' => 'active',
                        'produit' => ['id' => '3', 'nom' => 'Tomate', 'categorie' => 'legume', 'actif' => true],
                    ],
                    [
                        'id' => '502',
                        'fournisseur_id' => '8',
                        'produit_id' => '4',
                        'quantite_disponible_kg' => '100.000',
                        'quantite_min_kg' => '1.000',
                        'prix_kg' => '5.00',
                        'statut' => 'active',
                        'produit' => ['id' => '4', 'nom' => 'Courgette', 'categorie' => 'legume', 'actif' => true],
                    ],
                ],
            ], 200),
        ]);

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes', [
                'mode_livraison' => 'retrait',
                'lignes' => [
                    ['offre_id' => 501, 'quantite_kg' => 5],
                    ['offre_id' => 502, 'quantite_kg' => 5],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'fournisseurs_multiples');
    }

    public function test_acceptation_reserve_le_stock_chez_catalogue(): void
    {
        $commande = $this->commande();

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

        $this->assertDatabaseHas('commandes', ['id' => $commande->id, 'statut' => 'acceptee']);
    }

    public function test_acceptation_refusee_si_une_reservation_echoue_et_les_reservations_sont_liberees(): void
    {
        $commande = $this->commande();

        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/*' => Http::response([
                'fournisseur' => ['id' => '7', 'utilisateur_id' => '20', 'statut_validation' => 'valide'],
            ]),
            '*/api/catalogue/reservations' => Http::response([
                'erreur' => 'Stock insuffisant : 2.000 kg disponibles.',
                'code' => 'stock_insuffisant',
            ], 409),
            '*/api/catalogue/reservations/*/liberer' => Http::response(['liberations' => 0], 200),
        ]);

        $this->withHeaders($this->entetes('fournisseur', '20'))
            ->postJson('/api/commandes/'.$commande->id.'/accepter')
            ->assertStatus(422)
            ->assertJsonPath('code', 'stock_insuffisant');

        $this->assertDatabaseHas('commandes', ['id' => $commande->id, 'statut' => 'en_attente']);

        Http::assertSent(fn ($requete) => str_contains($requete->url(), '/api/catalogue/reservations/'.$commande->id.'/liberer'));
    }

    public function test_la_reception_partielle_cree_une_reclamation_et_publie_l_evenement(): void
    {
        Event::fake([CommandeReceptionnee::class]);

        $commande = $this->commande(
            ['statut' => 'livree'],
            [
                ['offre_id' => '501', 'produit_id' => '3', 'produit_nom' => 'Tomate', 'quantite_kg' => '10.000', 'prix_kg' => '10.00'],
                ['offre_id' => '502', 'produit_id' => '4', 'produit_nom' => 'Courgette', 'quantite_kg' => '5.000', 'prix_kg' => '8.00'],
            ],
        );

        $lignes = $commande->lignes->values();

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes/'.$commande->id.'/reception', [
                'lignes' => [
                    ['ligne_id' => $lignes[0]->id, 'quantite_recue_kg' => 8],
                    ['ligne_id' => $lignes[1]->id, 'quantite_recue_kg' => 5],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('commande.statut', 'litige');

        $this->assertDatabaseHas('reclamations', [
            'commande_id' => $commande->id,
            'motif' => 'poids_manquant',
            'ecart_pct' => '20.00',
        ]);

        Event::assertDispatched(CommandeReceptionnee::class, function (CommandeReceptionnee $evenement) use ($commande) {
            $payload = $evenement->payload();

            return $payload['commande_id'] === (string) $commande->id
                && $payload['marchand_id'] === '10'
                && count($payload['lignes']) === 2
                && $payload['lignes'][0]['quantite_recue_kg'] === '8.000';
        });
    }

    public function test_la_reception_conforme_passe_en_receptionnee(): void
    {
        Event::fake([CommandeReceptionnee::class]);

        $commande = $this->commande(['statut' => 'livree']);

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes/'.$commande->id.'/reception', [
                'lignes' => [
                    ['ligne_id' => $commande->lignes->first()->id, 'quantite_recue_kg' => 10],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('commande.statut', 'receptionnee');

        $this->assertSame(0, Reclamation::query()->where('commande_id', $commande->id)->count());
        Event::assertDispatched(CommandeReceptionnee::class);
    }

    public function test_les_paiements_partiels_mettent_a_jour_le_statut_et_refusent_le_depassement(): void
    {
        $commande = $this->commande(['statut' => 'acceptee', 'montant_total' => '100.00']);

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes/'.$commande->id.'/paiements', ['montant' => 40, 'mode' => 'especes'])
            ->assertCreated()
            ->assertJsonPath('commande.statut_paiement', 'partiel')
            ->assertJsonPath('commande.montant_paye', '40.00');

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes/'.$commande->id.'/paiements', ['montant' => 60, 'mode' => 'virement'])
            ->assertCreated()
            ->assertJsonPath('commande.statut_paiement', 'paye');

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes/'.$commande->id.'/paiements', ['montant' => 10, 'mode' => 'especes'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'montant_depasse');
    }

    public function test_annulation_libre_avant_acceptation_puis_approbation_fournisseur(): void
    {
        $libre = $this->commande();

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes/'.$libre->id.'/annuler')
            ->assertOk()
            ->assertJsonPath('commande.statut', 'annulee');

        $acceptee = $this->commande(['statut' => 'acceptee']);

        $this->withHeaders($this->entetes('marchand', '10', '1'))
            ->postJson('/api/commandes/'.$acceptee->id.'/annuler')
            ->assertStatus(409)
            ->assertJsonPath('code', 'approbation_fournisseur_requise');

        $this->assertDatabaseHas('commandes', ['id' => $acceptee->id, 'statut' => 'acceptee']);

        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/*' => Http::response([
                'fournisseur' => ['id' => '7', 'utilisateur_id' => '20', 'statut_validation' => 'valide'],
            ]),
            '*/api/catalogue/reservations/*/liberer' => Http::response(['liberations' => 1], 200),
        ]);

        $this->withHeaders($this->entetes('fournisseur', '20'))
            ->postJson('/api/commandes/'.$acceptee->id.'/annuler')
            ->assertOk()
            ->assertJsonPath('commande.statut', 'annulee');

        $this->assertDatabaseHas('commandes', ['id' => $acceptee->id, 'statut' => 'annulee']);
    }

    public function test_un_autre_fournisseur_ne_peut_pas_accepter_la_commande(): void
    {
        $commande = $this->commande();

        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/*' => Http::response([
                'fournisseur' => ['id' => '99', 'utilisateur_id' => '30', 'statut_validation' => 'valide'],
            ]),
        ]);

        $this->withHeaders($this->entetes('fournisseur', '30'))
            ->postJson('/api/commandes/'.$commande->id.'/accepter')
            ->assertStatus(403)
            ->assertJsonPath('code', 'acces_refuse');
    }
}
