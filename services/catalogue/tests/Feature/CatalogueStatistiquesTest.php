<?php

namespace Tests\Feature;

use App\Models\Offre;
use App\Models\Produit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class CatalogueStatistiquesTest extends TestCase
{
    use DatabaseTransactions;

    private const FOURNISSEUR = '770101';

    private const AUTRE_FOURNISSEUR = '770102';

    private function entetes(string $role, string $id = '20'): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $role === 'responsable' ? '1' : null,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    /** auth-users simulé : le compte 20 porte le fournisseur 770101. */
    private function fauxFournisseur(): void
    {
        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/20' => Http::response([
                'fournisseur' => [
                    'id' => self::FOURNISSEUR,
                    'utilisateur_id' => '20',
                    'statut_validation' => 'valide',
                ],
            ]),
        ]);
    }

    private function produit(string $categorie): Produit
    {
        return Produit::create([
            'nom' => 'Zzstat '.Str::lower(Str::random(10)),
            'categorie' => $categorie,
            'actif' => true,
        ]);
    }

    private function offre(Produit $produit, array $attributs = []): Offre
    {
        return Offre::create(array_merge([
            'fournisseur_id' => self::FOURNISSEUR,
            'produit_id' => $produit->id,
            'quantite_disponible_kg' => '100.000',
            'quantite_min_kg' => '1.000',
            'prix_kg' => '10.00',
            'qualite' => 'premiere',
            'date_publication' => now(),
            'statut' => 'active',
        ], $attributs));
    }

    private static function valeurs(array $serie): array
    {
        return array_combine(array_column($serie, 'libelle'), array_column($serie, 'valeur'));
    }

    public function test_un_fournisseur_ne_voit_que_ses_offres(): void
    {
        $this->fauxFournisseur();

        $tomate = $this->produit('legume');
        $carotte = $this->produit('legume');
        $figue = $this->produit('fruit');

        $this->offre($tomate, ['prix_kg' => '6.00']);
        $this->offre($tomate, ['prix_kg' => '8.00']);
        $this->offre($carotte, ['prix_kg' => '5.00']);
        $this->offre($figue, ['prix_kg' => '20.00']);
        $this->offre($figue, ['prix_kg' => '1.00', 'statut' => 'retiree']);
        $this->offre($figue, ['prix_kg' => '99.00', 'fournisseur_id' => self::AUTRE_FOURNISSEUR]);

        $reponse = $this->withHeaders($this->entetes('fournisseur'))
            ->getJson('/api/catalogue/statistiques')
            ->assertOk()
            ->assertJsonStructure([
                'periode' => ['debut', 'fin'],
                'series' => ['offres_actives_par_categorie', 'prix_moyen_par_produit', 'offres_publiees_par_mois'],
                'totaux' => ['offres_actives', 'produits_proposes', 'offres_publiees'],
            ]);

        $this->assertSame(
            ['legume' => 3, 'fruit' => 1, 'autre' => 0],
            self::valeurs($reponse->json('series.offres_actives_par_categorie')),
        );

        $this->assertEquals(
            [$carotte->nom => 5.0, $figue->nom => 20.0, $tomate->nom => 7.0],
            self::valeurs($reponse->json('series.prix_moyen_par_produit')),
        );

        $reponse->assertJsonPath('totaux.offres_actives', 4)
            ->assertJsonPath('totaux.produits_proposes', 3)
            ->assertJsonPath('totaux.offres_publiees', 5);
    }

    public function test_les_mois_sans_offre_publiee_valent_zero(): void
    {
        $this->fauxFournisseur();
        $produit = $this->produit('legume');

        $this->offre($produit, ['date_publication' => now()->startOfMonth()->subMonthsNoOverflow(2)->addDays(3)]);
        $this->offre($produit, ['date_publication' => now()->startOfMonth()->subMonthsNoOverflow(2)->addDays(10)]);
        $this->offre($produit, ['date_publication' => now()->startOfMonth()->addHours(10)]);
        // Hors période (7 mois) : ignorée.
        $this->offre($produit, ['date_publication' => now()->startOfMonth()->subMonthsNoOverflow(7)]);

        $reponse = $this->withHeaders($this->entetes('fournisseur'))
            ->getJson('/api/catalogue/statistiques')
            ->assertOk()
            ->assertJsonPath('periode.debut', now()->startOfMonth()->subMonthsNoOverflow(5)->toDateString())
            ->assertJsonPath('periode.fin', now()->endOfMonth()->toDateString());

        $serie = $reponse->json('series.offres_publiees_par_mois');

        $this->assertCount(6, $serie);
        $this->assertSame([0, 0, 0, 2, 0, 1], array_column($serie, 'valeur'));
        $this->assertSame(now()->subMonthsNoOverflow(5)->format('Y-m'), $serie[0]['libelle']);
        $this->assertSame(now()->format('Y-m'), $serie[5]['libelle']);
        $reponse->assertJsonPath('totaux.offres_publiees', 3);

        $douze = $this->withHeaders($this->entetes('fournisseur'))
            ->getJson('/api/catalogue/statistiques?mois=12')
            ->assertOk()
            ->json('series.offres_publiees_par_mois');

        $this->assertCount(12, $douze);
        $this->assertSame(4, array_sum(array_column($douze, 'valeur')));
    }

    public function test_un_administrateur_voit_toutes_les_offres(): void
    {
        $avant = $this->withHeaders($this->entetes('admin', '1'))
            ->getJson('/api/catalogue/statistiques')
            ->assertOk()
            ->json('totaux.offres_actives');

        $produit = $this->produit('autre');
        $this->offre($produit, ['fournisseur_id' => self::AUTRE_FOURNISSEUR]);
        $this->offre($produit);

        $this->withHeaders($this->entetes('admin', '1'))
            ->getJson('/api/catalogue/statistiques')
            ->assertOk()
            ->assertJsonPath('totaux.offres_actives', $avant + 2);

        $this->withHeaders($this->entetes('responsable', '2'))
            ->getJson('/api/catalogue/statistiques')
            ->assertOk()
            ->assertJsonPath('totaux.offres_actives', $avant + 2);
    }

    public function test_le_parametre_mois_est_borne(): void
    {
        foreach (['0', '25', 'abc'] as $mois) {
            $this->withHeaders($this->entetes('admin', '1'))
                ->getJson('/api/catalogue/statistiques?mois='.$mois)
                ->assertStatus(422)
                ->assertJsonPath('code', 'validation');
        }

        $this->withHeaders($this->entetes('admin', '1'))
            ->getJson('/api/catalogue/statistiques?mois=24')
            ->assertOk()
            ->assertJsonCount(24, 'series.offres_publiees_par_mois');
    }

    public function test_les_autres_roles_n_ont_pas_acces(): void
    {
        foreach (['marchand', 'client', 'livreur'] as $role) {
            $this->withHeaders($this->entetes($role, '30'))
                ->getJson('/api/catalogue/statistiques')
                ->assertStatus(403)
                ->assertJsonPath('code', 'role_insuffisant');
        }

        $this->flushHeaders()->getJson('/api/catalogue/statistiques')->assertStatus(401);
    }
}
