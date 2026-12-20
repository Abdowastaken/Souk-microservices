<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Models\Vente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class StockStatistiquesTest extends TestCase
{
    use DatabaseTransactions;

    /** Marchands fictifs, absents du jeu de démonstration. */
    private const MARCHAND = '880020';

    private const AUTRE_MARCHAND = '880021';

    private function entetes(string $id = self::MARCHAND, string $role = 'marchand'): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => '1',
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    private function stock(string $produitId, string $nom, string $quantite, string $seuil, string $marchand = self::MARCHAND): Stock
    {
        return Stock::create([
            'marchand_id' => $marchand,
            'produit_id' => $produitId,
            'produit_nom' => $nom,
            'quantite_kg' => $quantite,
            'prix_vente_kg' => '10.00',
            'seuil_alerte_kg' => $seuil,
        ]);
    }

    /**
     * @param  array<int, array{0: Stock, 1: string}>  $lignes  [stock, quantité]
     */
    private function vente(int $decalage, string $statut, array $lignes, string $marchand = self::MARCHAND): Vente
    {
        $date = now()->startOfMonth()->subMonthsNoOverflow($decalage)->addDays($decalage === 0 ? 0 : 9)->setTime($decalage === 0 ? 0 : 15, 1);
        $total = '0.00';

        foreach ($lignes as [$stock, $quantite]) {
            $total = bcadd($total, bcmul($quantite, (string) $stock->prix_vente_kg, 2), 2);
        }

        $vente = new Vente([
            'marchand_id' => $marchand,
            'total' => $total,
            'statut' => $statut,
            'confirmee_le' => $statut === 'confirmee' ? $date->toDateTimeString() : null,
        ]);
        $vente->forceFill(['created_at' => $date->toDateTimeString()])->save();

        foreach ($lignes as [$stock, $quantite]) {
            $vente->lignes()->create([
                'stock_id' => $stock->id,
                'quantite_kg' => $quantite,
                'prix_kg' => (string) $stock->prix_vente_kg,
            ]);
        }

        return $vente;
    }

    public function test_les_statistiques_correspondent_aux_ventes_confirmees_du_marchand(): void
    {
        $tomate = $this->stock('1', 'Tomate', '50.000', '10.000');
        $carotte = $this->stock('3', 'Carotte', '4.000', '10.000');   // en alerte
        $orange = $this->stock('6', 'Orange', '10.000', '10.000');    // en alerte (égalité)

        $this->vente(1, 'confirmee', [[$tomate, '5.000'], [$carotte, '2.000']]);   // 70.00
        $this->vente(1, 'confirmee', [[$tomate, '3.000']]);                        // 30.00
        $this->vente(3, 'confirmee', [[$orange, '4.000']]);                        // 40.00
        $this->vente(0, 'confirmee', [[$carotte, '1.000']]);                       // 10.00
        $this->vente(2, 'brouillon', [[$tomate, '100.000']]);
        $this->vente(2, 'annulee', [[$orange, '100.000']]);
        $this->vente(9, 'confirmee', [[$orange, '100.000']]);                      // hors période

        // Un autre marchand ne doit jamais apparaître.
        $autre = $this->stock('1', 'Tomate', '1.000', '50.000', self::AUTRE_MARCHAND);
        $this->vente(1, 'confirmee', [[$autre, '500.000']], self::AUTRE_MARCHAND);

        $reponse = $this->withHeaders($this->entetes())
            ->getJson('/api/stock/statistiques')
            ->assertOk()
            ->assertJsonStructure([
                'periode' => ['debut', 'fin'],
                'series' => ['ventes_confirmees_par_mois', 'chiffre_affaires_par_mois', 'top_produits_vendus_kg', 'stocks_en_alerte'],
                'totaux' => ['ventes_confirmees', 'chiffre_affaires', 'stocks_en_alerte'],
            ]);

        // Mois -5 … 0.
        $this->assertSame([0, 0, 1, 0, 2, 1], array_column($reponse->json('series.ventes_confirmees_par_mois'), 'valeur'));
        $this->assertEquals([0, 0, 40, 0, 100, 10], array_column($reponse->json('series.chiffre_affaires_par_mois'), 'valeur'));

        $top = $reponse->json('series.top_produits_vendus_kg');
        $this->assertSame(['Tomate', 'Orange', 'Carotte'], array_column($top, 'libelle'));
        $this->assertEquals([8, 4, 3], array_column($top, 'valeur'));

        $this->assertSame(['Carotte', 'Orange'], array_column($reponse->json('series.stocks_en_alerte'), 'libelle'));

        $reponse->assertJsonPath('totaux.ventes_confirmees', 4)
            ->assertJsonPath('totaux.stocks_en_alerte', 2);
        $this->assertEquals(150, $reponse->json('totaux.chiffre_affaires'));
    }

    public function test_un_marchand_sans_vente_obtient_des_mois_a_zero(): void
    {
        $reponse = $this->withHeaders($this->entetes('880029'))
            ->getJson('/api/stock/statistiques?mois=4')
            ->assertOk()
            ->assertJsonPath('totaux.ventes_confirmees', 0)
            ->assertJsonPath('totaux.stocks_en_alerte', 0)
            ->assertJsonPath('series.top_produits_vendus_kg', []);

        $serie = $reponse->json('series.ventes_confirmees_par_mois');
        $this->assertCount(4, $serie);
        $this->assertSame([0, 0, 0, 0], array_column($serie, 'valeur'));
        $this->assertSame(now()->subMonthsNoOverflow(3)->format('Y-m'), $serie[0]['libelle']);
    }

    public function test_le_top_produits_est_limite_a_cinq(): void
    {
        foreach (range(1, 7) as $i) {
            $stock = $this->stock((string) (100 + $i), 'Produit '.$i, '100.000', '0.000');
            $this->vente(1, 'confirmee', [[$stock, number_format($i, 3, '.', '')]]);
        }

        $top = $this->withHeaders($this->entetes())
            ->getJson('/api/stock/statistiques')
            ->assertOk()
            ->json('series.top_produits_vendus_kg');

        $this->assertSame(['Produit 7', 'Produit 6', 'Produit 5', 'Produit 4', 'Produit 3'], array_column($top, 'libelle'));
    }

    public function test_seul_un_marchand_y_accede(): void
    {
        foreach (['admin', 'responsable', 'fournisseur', 'client', 'livreur'] as $role) {
            $this->withHeaders($this->entetes('30', $role))
                ->getJson('/api/stock/statistiques')
                ->assertStatus(403)
                ->assertJsonPath('code', 'role_insuffisant');
        }

        $this->flushHeaders()->getJson('/api/stock/statistiques')->assertStatus(401);
    }

    public function test_le_parametre_mois_est_borne(): void
    {
        $this->withHeaders($this->entetes())
            ->getJson('/api/stock/statistiques?mois=0')
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');
    }
}
