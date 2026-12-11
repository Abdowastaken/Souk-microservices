<?php

namespace Tests\Feature;

use App\Models\FournisseurBloque;
use App\Models\Offre;
use App\Models\Produit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class CatalogueTest extends TestCase
{
    use DatabaseTransactions;

    private function entetesJwt(string $role, ?int $marcheId = null, string $id = '20'): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $marcheId === null ? null : (string) $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    private function entetesService(): array
    {
        return ['X-Service-Token' => (string) config('souk.service_token')];
    }

    /**
     * Simule auth-users : le compte utilisateur 20 porte le fournisseur 1.
     */
    private function fauxFournisseur(string $statut = 'valide', string $fournisseurId = '1'): void
    {
        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/20' => Http::response([
                'fournisseur' => [
                    'id' => $fournisseurId,
                    'utilisateur_id' => '20',
                    'type' => 'ferme',
                    'ville' => 'Berkane',
                    'statut_validation' => $statut,
                ],
            ]),
            '*/interne/fournisseurs/*' => Http::response([
                'fournisseur' => [
                    'id' => $fournisseurId,
                    'utilisateur_id' => '20',
                    'statut_validation' => $statut,
                ],
            ]),
        ]);
    }

    private function produit(string $nom = 'Tomate'): Produit
    {
        return Produit::updateOrCreate(['nom' => $nom], ['categorie' => 'legume', 'actif' => true]);
    }

    private function offre(string $fournisseurId, Produit $produit, string $quantite = '100.000'): Offre
    {
        return Offre::create([
            'fournisseur_id' => $fournisseurId,
            'produit_id' => $produit->id,
            'quantite_disponible_kg' => $quantite,
            'quantite_min_kg' => '1.000',
            'prix_kg' => '7.50',
            'qualite' => 'premiere',
            'statut' => 'active',
        ]);
    }

    public function test_un_admin_cree_un_produit_et_un_fournisseur_ne_peut_pas(): void
    {
        $this->withHeaders($this->entetesJwt('admin', null, '1'))
            ->postJson('/api/catalogue/produits', ['nom' => 'Courgette', 'categorie' => 'legume'])
            ->assertCreated()
            ->assertJsonPath('produit.actif', true);

        $this->withHeaders($this->entetesJwt('fournisseur', null, '20'))
            ->postJson('/api/catalogue/produits', ['nom' => 'Navet', 'categorie' => 'legume'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');
    }

    public function test_un_fournisseur_non_valide_ne_peut_pas_publier(): void
    {
        $this->fauxFournisseur('en_attente');
        $produit = $this->produit();

        $this->withHeaders($this->entetesJwt('fournisseur'))
            ->postJson('/api/catalogue/offres', [
                'produit_id' => $produit->id,
                'quantite_disponible_kg' => 50,
                'prix_kg' => 6.5,
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'fournisseur_non_valide');
    }

    public function test_un_fournisseur_valide_publie_une_offre(): void
    {
        $this->fauxFournisseur('valide');
        $produit = $this->produit();

        $this->withHeaders($this->entetesJwt('fournisseur'))
            ->postJson('/api/catalogue/offres', [
                'produit_id' => $produit->id,
                'quantite_disponible_kg' => 50,
                'quantite_min_kg' => 5,
                'prix_kg' => 6.5,
                'qualite' => 'extra',
            ])
            ->assertCreated()
            ->assertJsonPath('offre.fournisseur_id', '1')
            ->assertJsonPath('offre.statut', 'active')
            ->assertJsonPath('offre.qualite', 'extra');
    }

    public function test_le_listing_exclut_les_fournisseurs_bloques_du_marche_et_les_blocages_globaux(): void
    {
        $produit = $this->produit();

        $offre1 = $this->offre('1', $produit);
        $offre2 = $this->offre('2', $produit);
        $offre3 = $this->offre('3', $produit);

        // Fournisseur 2 bloqué globalement, fournisseur 3 bloqué pour le marché 1.
        FournisseurBloque::create(['fournisseur_id' => '2', 'marche_id' => null]);
        FournisseurBloque::create(['fournisseur_id' => '3', 'marche_id' => '1']);

        $marche = collect(
            $this->withHeaders($this->entetesJwt('marchand', 1))
                ->getJson('/api/catalogue/offres')
                ->assertOk()
                ->json('offres'),
        )->pluck('id')->all();

        $this->assertContains((string) $offre1->id, $marche);
        $this->assertNotContains((string) $offre2->id, $marche);
        $this->assertNotContains((string) $offre3->id, $marche);

        // Un visiteur anonyme ne subit que les blocages globaux.
        // flushHeaders() : les en-têtes d'un test Laravel persistent entre requêtes.
        $this->flushHeaders();

        $anonyme = collect(
            $this->getJson('/api/catalogue/offres')->assertOk()->json('offres'),
        )->pluck('id')->all();

        $this->assertContains((string) $offre1->id, $anonyme);
        $this->assertNotContains((string) $offre2->id, $anonyme);
        $this->assertContains((string) $offre3->id, $anonyme);
    }

    public function test_reservation_et_libération_restituent_le_stock(): void
    {
        $produit = $this->produit();
        $offre = $this->offre('1', $produit, '100.000');

        $this->withHeaders($this->entetesService())
            ->postJson('/api/catalogue/reservations', [
                'commande_id' => 500,
                'offre_id' => $offre->id,
                'quantite_kg' => 30,
                'marche_id' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('deja_reservee', false)
            ->assertJsonPath('reservation.statut', 'reservee');

        $this->assertSame('70.000', $offre->fresh()->quantite_disponible_kg);

        // Rejouer la même réservation est idempotent : pas de double décrément.
        $this->withHeaders($this->entetesService())
            ->postJson('/api/catalogue/reservations', [
                'commande_id' => 500,
                'offre_id' => $offre->id,
                'quantite_kg' => 30,
            ])
            ->assertOk()
            ->assertJsonPath('deja_reservee', true);

        $this->assertSame('70.000', $offre->fresh()->quantite_disponible_kg);

        $this->withHeaders($this->entetesService())
            ->postJson('/api/catalogue/reservations/500/liberer')
            ->assertOk()
            ->assertJsonPath('liberations', 1);

        $this->assertSame('100.000', $offre->fresh()->quantite_disponible_kg);
    }

    public function test_stock_insuffisant_et_fournisseur_bloque(): void
    {
        $produit = $this->produit();
        $offre = $this->offre('1', $produit, '10.000');

        $this->withHeaders($this->entetesService())
            ->postJson('/api/catalogue/reservations', [
                'commande_id' => 501,
                'offre_id' => $offre->id,
                'quantite_kg' => 50,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'stock_insuffisant');

        FournisseurBloque::create(['fournisseur_id' => '1', 'marche_id' => null]);

        $this->withHeaders($this->entetesService())
            ->postJson('/api/catalogue/reservations', [
                'commande_id' => 502,
                'offre_id' => $offre->id,
                'quantite_kg' => 1,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'fournisseur_bloque');
    }

    public function test_les_reservations_exigent_le_jeton_de_service(): void
    {
        $produit = $this->produit();
        $offre = $this->offre('1', $produit);

        $this->postJson('/api/catalogue/reservations', [
            'commande_id' => 503,
            'offre_id' => $offre->id,
            'quantite_kg' => 1,
        ])->assertStatus(401)->assertJsonPath('code', 'jeton_service_invalide');
    }
}
