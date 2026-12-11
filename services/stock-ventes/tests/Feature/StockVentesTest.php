<?php

namespace Tests\Feature;

use App\Messaging\TraitementEvenements;
use App\Models\MouvementStock;
use App\Models\Stock;
use App\Models\Vente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class StockVentesTest extends TestCase
{
    use DatabaseTransactions;

    private function entetes(string $id = '10'): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => 'marchand',
            'marche_id' => '1',
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    private function stock(array $attributs = []): Stock
    {
        return Stock::create(array_merge([
            'marchand_id' => '10',
            'produit_id' => '3',
            'produit_nom' => 'Tomate',
            'quantite_kg' => '100.000',
            'prix_vente_kg' => '12.00',
            'seuil_alerte_kg' => '10.000',
        ], $attributs));
    }

    public function test_commande_receptionnee_alimente_le_stock_une_seule_fois(): void
    {
        $traitement = app(TraitementEvenements::class);

        $enveloppe = [
            'evenement_id' => (string) Str::uuid(),
            'type' => 'commande.receptionnee',
            'survenu_le' => now()->toIso8601String(),
            'correlation_id' => (string) Str::uuid(),
            'payload' => [
                'commande_id' => '9001',
                'marchand_id' => '10',
                'marche_id' => '1',
                'lignes' => [[
                    'produit_id' => '3',
                    'produit_nom' => 'Tomate',
                    'quantite_recue_kg' => '12.500',
                    'prix_kg' => '7.50',
                ]],
            ],
        ];

        $this->assertSame('traite', $traitement->traiter($enveloppe));
        $this->assertSame('deja_traite', $traitement->traiter($enveloppe));

        $stock = Stock::query()->where('marchand_id', '10')->where('produit_id', '3')->firstOrFail();

        $this->assertSame('12.500', (string) $stock->quantite_kg);
        $this->assertSame('7.50', (string) $stock->prix_vente_kg);
        $this->assertSame(1, MouvementStock::query()
            ->where('stock_id', $stock->id)
            ->where('type', 'reception')
            ->where('reference_type', 'commande')
            ->where('reference_id', '9001')
            ->count());
    }

    public function test_une_vente_brouillon_ne_touche_pas_au_stock_puis_la_confirmation_le_decremente(): void
    {
        $stock = $this->stock();

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes', [
                'lignes' => [['stock_id' => $stock->id, 'quantite_kg' => 20]],
            ])
            ->assertCreated()
            ->assertJsonPath('vente.statut', 'brouillon')
            ->assertJsonPath('vente.total', '240.00');

        $vente = Vente::query()->where('marchand_id', '10')->latest('id')->firstOrFail();

        $this->assertSame('100.000', (string) $stock->fresh()->quantite_kg);
        $this->assertSame(0, MouvementStock::query()
            ->where('stock_id', $stock->id)
            ->where('reference_type', 'vente')
            ->where('reference_id', $vente->id)
            ->count());

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes/'.$vente->id.'/confirmer')
            ->assertOk()
            ->assertJsonPath('vente.statut', 'confirmee');

        $this->assertSame('80.000', (string) $stock->fresh()->quantite_kg);
        $this->assertDatabaseHas('mouvements_stock', [
            'stock_id' => $stock->id,
            'type' => 'vente',
            'quantite_kg' => '-20.000',
            'reference_id' => $vente->id,
        ]);
    }

    public function test_la_confirmation_refuse_un_stock_insuffisant_sans_rien_ecrire(): void
    {
        $stock = $this->stock(['quantite_kg' => '10.000']);

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes', [
                'lignes' => [['stock_id' => $stock->id, 'quantite_kg' => 25]],
            ])
            ->assertCreated();

        $vente = Vente::query()->where('marchand_id', '10')->latest('id')->firstOrFail();

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes/'.$vente->id.'/confirmer')
            ->assertStatus(422)
            ->assertJsonPath('code', 'stock_insuffisant');

        $this->assertSame('10.000', (string) $stock->fresh()->quantite_kg);
        $this->assertSame('brouillon', $vente->fresh()->statut);
        $this->assertSame(0, MouvementStock::query()
            ->where('stock_id', $stock->id)
            ->where('reference_type', 'vente')
            ->where('reference_id', $vente->id)
            ->count());
    }

    public function test_deux_ventes_concurrentes_ne_survendent_pas_le_stock(): void
    {
        $stock = $this->stock(['quantite_kg' => '10.000']);

        foreach ([1, 2] as $_) {
            $this->withHeaders($this->entetes())
                ->postJson('/api/stock/ventes', [
                    'lignes' => [['stock_id' => $stock->id, 'quantite_kg' => 8]],
                ])
                ->assertCreated();
        }

        $ventes = Vente::query()->where('marchand_id', '10')->orderBy('id')->get();

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes/'.$ventes[0]->id.'/confirmer')
            ->assertOk();

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes/'.$ventes[1]->id.'/confirmer')
            ->assertStatus(422)
            ->assertJsonPath('code', 'stock_insuffisant');

        $this->assertSame('2.000', (string) $stock->fresh()->quantite_kg);
        $this->assertSame(1, MouvementStock::query()
            ->where('stock_id', $stock->id)
            ->where('type', 'vente')
            ->count());
    }

    public function test_annuler_une_vente_confirmee_restitue_le_stock(): void
    {
        $stock = $this->stock();

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes', [
                'lignes' => [['stock_id' => $stock->id, 'quantite_kg' => 15]],
            ])
            ->assertCreated();

        $vente = Vente::query()->where('marchand_id', '10')->latest('id')->firstOrFail();

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes/'.$vente->id.'/confirmer')
            ->assertOk();

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/ventes/'.$vente->id.'/annuler')
            ->assertOk()
            ->assertJsonPath('vente.statut', 'annulee');

        $this->assertSame('100.000', (string) $stock->fresh()->quantite_kg);
        $this->assertDatabaseHas('mouvements_stock', [
            'stock_id' => $stock->id,
            'type' => 'annulation_vente',
            'quantite_kg' => '15.000',
            'reference_id' => $vente->id,
        ]);
    }

    public function test_les_pertes_et_ajustements_sont_histories_et_ne_rendent_pas_le_stock_negatif(): void
    {
        $stock = $this->stock(['quantite_kg' => '10.000', 'seuil_alerte_kg' => '2.000']);

        $this->withHeaders($this->entetes())
            ->putJson('/api/stock/stocks/'.$stock->id, ['prix_vente_kg' => 15, 'seuil_alerte_kg' => 4])
            ->assertOk()
            ->assertJsonPath('stock.prix_vente_kg', '15.00')
            ->assertJsonPath('stock.seuil_alerte_kg', '4.000');

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/stocks/'.$stock->id.'/mouvements', [
                'type' => 'perte',
                'quantite_kg' => 3,
                'motif' => 'Produit abîmé',
            ])
            ->assertCreated()
            ->assertJsonPath('mouvement.quantite_kg', '-3.000');

        $this->assertSame('7.000', (string) $stock->fresh()->quantite_kg);

        $this->withHeaders($this->entetes())
            ->postJson('/api/stock/stocks/'.$stock->id.'/mouvements', [
                'type' => 'ajustement',
                'quantite_kg' => -8,
                'motif' => 'Inventaire',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'stock_insuffisant');

        $this->assertSame('7.000', (string) $stock->fresh()->quantite_kg);
    }

    public function test_les_alertes_listent_les_stocks_sous_le_seuil(): void
    {
        $bas = $this->stock([
            'produit_id' => '3',
            'produit_nom' => 'Tomate',
            'quantite_kg' => '5.000',
            'seuil_alerte_kg' => '10.000',
        ]);

        $this->stock([
            'produit_id' => '4',
            'produit_nom' => 'Courgette',
            'quantite_kg' => '50.000',
            'seuil_alerte_kg' => '10.000',
        ]);

        $this->withHeaders($this->entetes())
            ->getJson('/api/stock/stocks/alertes')
            ->assertOk()
            ->assertJsonCount(1, 'alertes')
            ->assertJsonPath('alertes.0.id', (string) $bas->id)
            ->assertJsonPath('alertes.0.sous_seuil', true);
    }

    public function test_un_autre_marchand_ne_peut_pas_modifier_le_stock(): void
    {
        $stock = $this->stock();

        $this->withHeaders($this->entetes('11'))
            ->putJson('/api/stock/stocks/'.$stock->id, ['prix_vente_kg' => 20])
            ->assertStatus(403)
            ->assertJsonPath('code', 'acces_refuse');
    }

    public function test_un_evenement_invalide_est_rejete(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(TraitementEvenements::class)->traiter([
            'evenement_id' => (string) Str::uuid(),
            'type' => 'inconnu',
            'payload' => [],
        ]);
    }
}
