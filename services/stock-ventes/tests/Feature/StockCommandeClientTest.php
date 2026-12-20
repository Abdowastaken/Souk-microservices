<?php

namespace Tests\Feature;

use App\Messaging\TraitementEvenements;
use App\Models\MouvementStock;
use App\Models\ReservationClient;
use App\Models\Stock;
use App\Models\Vente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

/**
 * SOUK-36 : catalogue public de détail, réservations des commandes client,
 * libération, perte et vente en ligne.
 */
class StockCommandeClientTest extends TestCase
{
    use DatabaseTransactions;

    /** Marché propre aux tests : isole les stocks semés dans la base de démo. */
    private const MARCHE = '9101';

    protected function setUp(): void
    {
        parent::setUp();

        config(['souk.service_token' => 'jeton-service-test']);
        Cache::flush();
    }

    /** Catalogue et annuaires simulés (seules sources des catégories et noms). */
    private function fauxCatalogue(bool $catalogueEnPanne = false): void
    {
        Http::fake(function (\Illuminate\Http\Client\Request $requete) use ($catalogueEnPanne) {
            $url = $requete->url();

            if (str_contains($url, '/api/catalogue/public/produits')) {
                return $catalogueEnPanne
                    ? Http::response([], 500)
                    : Http::response([
                        'produits' => [
                            ['id' => 9101, 'nom' => 'Tomate test', 'categorie' => 'legume'],
                            ['id' => 9102, 'nom' => 'Orange test', 'categorie' => 'fruit'],
                            ['id' => 9103, 'nom' => 'Courgette test', 'categorie' => 'legume'],
                        ],
                        'pagination' => ['page' => 1, 'par_page' => 50, 'total' => 3, 'derniere_page' => 1],
                    ]);
            }

            if (preg_match('#/interne/marchands/(\d+)$#', $url, $m) === 1) {
                return Http::response(['marchand' => [
                    'id' => $m[1],
                    'prenom' => 'Salma',
                    'nom' => $m[1] === '9301' ? 'Bennani' : 'Tazi',
                    'marche_id' => self::MARCHE,
                    'statut' => 'actif',
                ]]);
            }

            if (preg_match('#/interne/marches/(\d+)$#', $url, $m) === 1) {
                return Http::response(['marche' => [
                    'id' => $m[1],
                    'nom' => 'Marché test',
                    'adresse' => 'Centre',
                    'ville' => 'Casablanca',
                    'latitude' => 33.5965,
                    'longitude' => -7.6108,
                    'statut' => 'actif',
                ]]);
            }

            return Http::response(['erreur' => 'Route non simulée : '.$url], 500);
        });
    }

    private function stock(array $attributs = []): Stock
    {
        return Stock::create(array_merge([
            'marchand_id' => '9301',
            'marche_id' => self::MARCHE,
            'produit_id' => '9101',
            'produit_nom' => 'Tomate test',
            'quantite_kg' => '20.000',
            'prix_vente_kg' => '9.00',
            'seuil_alerte_kg' => '5.000',
        ], $attributs));
    }

    private function service(): array
    {
        return ['X-Service-Token' => 'jeton-service-test'];
    }

    private function reserver(string $commandeId, array $lignes, string $marchandId = '9301')
    {
        return $this->withHeaders($this->service())->postJson('/api/stock/interne/reservations-client', [
            'commande_client_id' => $commandeId,
            'marchand_id' => $marchandId,
            'lignes' => $lignes,
        ]);
    }

    private function marchand(string $id = '9301', ?string $marcheId = self::MARCHE): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => 'marchand',
            'marche_id' => $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    // ------------------------------------------------------------------
    // Catalogue public
    // ------------------------------------------------------------------

    public function test_catalogue_public_sans_jeton_et_sans_donnee_personnelle(): void
    {
        $this->fauxCatalogue();
        $stock = $this->stock();
        $this->stock(['produit_id' => '9102', 'produit_nom' => 'Orange test', 'quantite_kg' => '0.000']);

        $reponse = $this->getJson('/api/stock/public/produits?marche_id='.self::MARCHE)
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('produits.0.stock_id', (string) $stock->id)
            ->assertJsonPath('produits.0.produit_nom', 'Tomate test')
            ->assertJsonPath('produits.0.categorie', 'legume')
            ->assertJsonPath('produits.0.marchand_nom', 'Salma Bennani')
            ->assertJsonPath('produits.0.marche_nom', 'Marché test')
            ->assertJsonPath('produits.0.prix_vente_kg', '9.00')
            ->assertJsonPath('produits.0.quantite_disponible_kg', '20.000');

        $this->assertEqualsCanonicalizing(
            ['stock_id', 'produit_id', 'produit_nom', 'categorie', 'marchand_id', 'marchand_nom', 'marche_id', 'marche_nom', 'prix_vente_kg', 'quantite_disponible_kg'],
            array_keys($reponse->json('produits.0')),
        );

        foreach (['telephone', 'email', 'cin', 'seuil_alerte_kg', 'mouvements'] as $champ) {
            $this->assertStringNotContainsString('"'.$champ.'"', $reponse->getContent());
        }
    }

    public function test_catalogue_public_filtres_tri_et_pagination(): void
    {
        $this->fauxCatalogue();
        $this->stock(['produit_id' => '9101', 'produit_nom' => 'Tomate test', 'prix_vente_kg' => '9.00']);
        $this->stock(['produit_id' => '9102', 'produit_nom' => 'Orange test', 'prix_vente_kg' => '7.00']);
        $this->stock(['produit_id' => '9103', 'produit_nom' => 'Courgette test', 'prix_vente_kg' => '11.00']);
        $this->stock(['marchand_id' => '9302', 'marche_id' => '9102', 'produit_nom' => 'Tomate autre marché']);

        $base = '/api/stock/public/produits?marche_id='.self::MARCHE;

        $this->getJson($base.'&categorie=legume')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('produits.0.produit_nom', 'Courgette test')
            ->assertJsonPath('produits.1.produit_nom', 'Tomate test');

        $this->getJson($base.'&categorie=fruit')->assertJsonPath('pagination.total', 1);

        $this->getJson($base.'&q=oran')
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('produits.0.produit_nom', 'Orange test');

        $this->getJson($base.'&tri=prix')
            ->assertJsonPath('produits.0.prix_vente_kg', '7.00')
            ->assertJsonPath('produits.2.prix_vente_kg', '11.00');

        $this->getJson($base.'&tri=prix_desc')->assertJsonPath('produits.0.prix_vente_kg', '11.00');

        $this->getJson($base.'&per_page=2&page=2')
            ->assertJsonPath('pagination.page', 2)
            ->assertJsonPath('pagination.par_page', 2)
            ->assertJsonPath('pagination.total', 3)
            ->assertJsonPath('pagination.derniere_page', 2)
            ->assertJsonCount(1, 'produits');

        $this->getJson($base.'&per_page=51')->assertUnprocessable()->assertJsonPath('code', 'validation');
        $this->getJson($base.'&categorie=viande')->assertUnprocessable();
    }

    public function test_fiche_produit_publique_triee_par_prix(): void
    {
        $this->fauxCatalogue();
        $this->stock(['marchand_id' => '9301', 'prix_vente_kg' => '10.00']);
        $this->stock(['marchand_id' => '9302', 'prix_vente_kg' => '8.50']);
        $this->stock(['marchand_id' => '9303', 'prix_vente_kg' => '7.00', 'quantite_kg' => '0.000']);

        $this->getJson('/api/stock/public/produits/9101?marche_id='.self::MARCHE)
            ->assertOk()
            ->assertJsonPath('produit.nom', 'Tomate test')
            ->assertJsonPath('produit.categorie', 'legume')
            ->assertJsonCount(2, 'stocks')
            ->assertJsonPath('stocks.0.prix_vente_kg', '8.50')
            ->assertJsonPath('stocks.1.prix_vente_kg', '10.00');

        $this->getJson('/api/stock/public/produits/987654')->assertNotFound()->assertJsonPath('code', 'ressource_introuvable');
    }

    public function test_catalogue_indisponible_ne_bloque_pas_la_liste_sans_filtre(): void
    {
        $this->fauxCatalogue(catalogueEnPanne: true);
        $this->stock();

        $this->getJson('/api/stock/public/produits?marche_id='.self::MARCHE)
            ->assertOk()
            ->assertJsonPath('produits.0.categorie', null)
            ->assertJsonPath('produits.0.marchand_nom', 'Salma Bennani')
            ->assertJsonPath('produits.0.marche_nom', 'Marché test');

        $this->getJson('/api/stock/public/produits?marche_id='.self::MARCHE.'&categorie=legume')
            ->assertStatus(503)
            ->assertJsonPath('code', 'service_indisponible');
    }

    public function test_catalogue_public_repli_silencieux_si_les_noms_sont_indisponibles(): void
    {
        $this->stock();

        Http::fake([
            '*/interne/marchands/*' => Http::response(['erreur' => 'Service indisponible.'], 503),
            '*/interne/marches/*' => Http::response([], 500),
            '*/api/catalogue/public/produits*' => Http::response([
                'produits' => [],
                'pagination' => ['page' => 1, 'par_page' => 50, 'total' => 0, 'derniere_page' => 1],
            ]),
        ]);

        $this->getJson('/api/stock/public/produits?marche_id='.self::MARCHE)
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('produits.0.marchand_nom', null)
            ->assertJsonPath('produits.0.marche_nom', null);

        $this->getJson('/api/stock/public/produits/9101?marche_id='.self::MARCHE)
            ->assertOk()
            ->assertJsonPath('stocks.0.marchand_nom', null)
            ->assertJsonPath('stocks.0.marche_nom', null);
    }

    // ------------------------------------------------------------------
    // Réservations internes
    // ------------------------------------------------------------------

    public function test_les_routes_internes_exigent_le_jeton_de_service(): void
    {
        $stock = $this->stock();

        $this->postJson('/api/stock/interne/reservations-client', [
            'commande_client_id' => 1, 'marchand_id' => 9301, 'lignes' => [['stock_id' => $stock->id, 'quantite_kg' => 1]],
        ])->assertUnauthorized()->assertJsonPath('code', 'jeton_service_invalide');

        $this->postJson('/api/stock/interne/reservations-client/1/liberer')->assertUnauthorized();
        $this->postJson('/api/stock/interne/reservations-client/1/perte')->assertUnauthorized();
        $this->postJson('/api/stock/interne/stocks/lot', ['stock_ids' => [$stock->id]])->assertUnauthorized();
    }

    public function test_reservation_atomique_du_dernier_kilo_une_seule_passe(): void
    {
        $stock = $this->stock(['quantite_kg' => '1.000']);

        $this->reserver('880001', [['stock_id' => $stock->id, 'quantite_kg' => 1]])
            ->assertCreated()
            ->assertJsonPath('reservations.0.quantite_kg', '1.000')
            ->assertJsonPath('reservations.0.statut', 'reservee');

        $this->reserver('880002', [['stock_id' => $stock->id, 'quantite_kg' => 1]])
            ->assertStatus(409)
            ->assertJsonPath('code', 'stock_insuffisant')
            ->assertJsonPath('details.0.stock_id', (string) $stock->id)
            ->assertJsonPath('details.0.demande_kg', '1.000')
            ->assertJsonPath('details.0.disponible_kg', '0.000');

        $this->assertSame('0.000', (string) $stock->fresh()->quantite_kg);
        $this->assertSame(0, ReservationClient::query()->where('commande_client_id', '880002')->count());
    }

    public function test_stock_insuffisant_sur_une_ligne_n_ecrit_rien(): void
    {
        $tomate = $this->stock(['quantite_kg' => '10.000']);
        $orange = $this->stock(['produit_id' => '9102', 'produit_nom' => 'Orange test', 'quantite_kg' => '2.000']);

        $this->reserver('880010', [
            ['stock_id' => $tomate->id, 'quantite_kg' => 4],
            ['stock_id' => $orange->id, 'quantite_kg' => 3],
        ])->assertStatus(409)
            ->assertJsonCount(1, 'details')
            ->assertJsonPath('details.0.produit_nom', 'Orange test');

        $this->assertSame('10.000', (string) $tomate->fresh()->quantite_kg);
        $this->assertSame('2.000', (string) $orange->fresh()->quantite_kg);
        $this->assertSame(0, MouvementStock::query()->where('reference_type', 'commande_client')->where('reference_id', '880010')->count());
    }

    public function test_reservation_idempotente_sur_la_commande(): void
    {
        $stock = $this->stock(['quantite_kg' => '10.000']);
        $lignes = [['stock_id' => $stock->id, 'quantite_kg' => 1.5], ['stock_id' => $stock->id, 'quantite_kg' => 1]];

        $this->reserver('880020', $lignes)->assertCreated()->assertJsonCount(1, 'reservations')
            ->assertJsonPath('reservations.0.quantite_kg', '2.500');
        $this->reserver('880020', $lignes)->assertOk()->assertJsonCount(1, 'reservations');

        $this->assertSame('7.500', (string) $stock->fresh()->quantite_kg);
        $this->assertSame(1, MouvementStock::query()
            ->where('stock_id', $stock->id)->where('type', 'reservation_client')->where('reference_id', '880020')->count());
    }

    public function test_reservation_refuse_le_stock_d_un_autre_marchand(): void
    {
        $stock = $this->stock(['marchand_id' => '9399']);

        $this->reserver('880030', [['stock_id' => $stock->id, 'quantite_kg' => 1]], '9301')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'stock_autre_marchand');

        $this->assertSame('20.000', (string) $stock->fresh()->quantite_kg);
    }

    public function test_liberation_idempotente_remet_le_stock_une_seule_fois(): void
    {
        $stock = $this->stock(['quantite_kg' => '10.000']);
        $this->reserver('880040', [['stock_id' => $stock->id, 'quantite_kg' => 4]])->assertCreated();

        $this->withHeaders($this->service())->postJson('/api/stock/interne/reservations-client/880040/liberer')
            ->assertOk()->assertJsonPath('liberees', 1)->assertJsonPath('reservations.0.statut', 'liberee');
        $this->withHeaders($this->service())->postJson('/api/stock/interne/reservations-client/880040/liberer')
            ->assertOk()->assertJsonPath('liberees', 0);

        $this->assertSame('10.000', (string) $stock->fresh()->quantite_kg);
        $this->assertSame(1, MouvementStock::query()
            ->where('stock_id', $stock->id)->where('type', 'liberation_client')->where('reference_id', '880040')->count());

        // Sans réservation : rien à libérer, pas d'erreur (compensation sûre).
        $this->withHeaders($this->service())->postJson('/api/stock/interne/reservations-client/880049/liberer')
            ->assertOk()->assertJsonPath('liberees', 0);
    }

    public function test_perte_idempotente_ne_modifie_pas_la_quantite(): void
    {
        $stock = $this->stock(['quantite_kg' => '10.000']);
        $this->reserver('880050', [['stock_id' => $stock->id, 'quantite_kg' => 3]])->assertCreated();
        $this->assertSame('7.000', (string) $stock->fresh()->quantite_kg);

        $this->withHeaders($this->service())->postJson('/api/stock/interne/reservations-client/880050/perte')
            ->assertOk()->assertJsonPath('perdues', 1)->assertJsonPath('reservations.0.statut', 'perdue');
        $this->withHeaders($this->service())->postJson('/api/stock/interne/reservations-client/880050/perte')
            ->assertOk()->assertJsonPath('perdues', 0);

        $this->assertSame('7.000', (string) $stock->fresh()->quantite_kg);

        $pertes = MouvementStock::query()->where('stock_id', $stock->id)->where('type', 'perte')->where('reference_id', '880050')->get();
        $this->assertCount(1, $pertes);
        $this->assertSame('0.000', (string) $pertes->first()->quantite_kg);
        $this->assertStringContainsString('3.000 kg', (string) $pertes->first()->motif);

        // Décision définitive : une marchandise perdue n'est plus remise en vente.
        $this->withHeaders($this->service())->postJson('/api/stock/interne/reservations-client/880050/liberer')
            ->assertStatus(409)->assertJsonPath('code', 'reservation_cloturee');

        $this->withHeaders($this->service())->postJson('/api/stock/interne/reservations-client/880059/perte')
            ->assertNotFound()->assertJsonPath('code', 'reservation_introuvable');
    }

    public function test_lot_de_stocks_pour_le_panier(): void
    {
        $stock = $this->stock();

        $this->withHeaders($this->service())->postJson('/api/stock/interne/stocks/lot', ['stock_ids' => [$stock->id, 987654]])
            ->assertOk()
            ->assertJsonCount(1, 'stocks')
            ->assertJsonPath('stocks.0.id', (string) $stock->id)
            ->assertJsonPath('stocks.0.marchand_id', '9301')
            ->assertJsonPath('stocks.0.marche_id', self::MARCHE)
            ->assertJsonPath('stocks.0.prix_vente_kg', '9.00');
    }

    // ------------------------------------------------------------------
    // Fin de commande et rattachement au marché
    // ------------------------------------------------------------------

    public function test_commande_client_terminee_cree_une_vente_en_ligne_sans_second_mouvement(): void
    {
        $stock = $this->stock(['quantite_kg' => '10.000']);
        $this->reserver('880060', [['stock_id' => $stock->id, 'quantite_kg' => 2]])->assertCreated();
        $mouvementsAvant = MouvementStock::query()->where('stock_id', $stock->id)->count();

        $enveloppe = [
            'evenement_id' => (string) Str::uuid(),
            'type' => 'commande.client.terminee',
            'payload' => [
                'commande_id' => '880060',
                'marchand_id' => '9301',
                'lignes' => [['stock_id' => (string) $stock->id, 'produit_id' => '9101', 'quantite_kg' => '2.000', 'prix_kg' => '9.00']],
            ],
        ];

        $traitement = app(TraitementEvenements::class);
        $this->assertSame('traite', $traitement->traiter($enveloppe));
        $this->assertSame('deja_traite', $traitement->traiter($enveloppe));

        // Un autre message (nouvel evenement_id) pour la même commande ne crée pas de doublon.
        $enveloppe['evenement_id'] = (string) Str::uuid();
        $this->assertSame('traite', $traitement->traiter($enveloppe));

        $ventes = Vente::query()->where('commande_client_id', '880060')->get();
        $this->assertCount(1, $ventes);
        $this->assertSame('en_ligne', $ventes->first()->canal);
        $this->assertSame('confirmee', $ventes->first()->statut);
        $this->assertSame('18.00', (string) $ventes->first()->total);
        $this->assertSame(1, $ventes->first()->lignes()->count());

        $this->assertSame('8.000', (string) $stock->fresh()->quantite_kg);
        $this->assertSame($mouvementsAvant, MouvementStock::query()->where('stock_id', $stock->id)->count());
        $this->assertSame('vendue', ReservationClient::query()->where('commande_client_id', '880060')->value('statut'));
    }

    public function test_reception_et_mise_a_jour_renseignent_le_marche(): void
    {
        $traitement = app(TraitementEvenements::class);
        $traitement->traiter([
            'evenement_id' => (string) Str::uuid(),
            'type' => 'commande.receptionnee',
            'payload' => [
                'commande_id' => '9901',
                'marchand_id' => '9304',
                'marche_id' => self::MARCHE,
                'lignes' => [['produit_id' => '9101', 'produit_nom' => 'Tomate test', 'quantite_recue_kg' => '5', 'prix_kg' => '6.00']],
            ],
        ]);

        $stock = Stock::query()->where('marchand_id', '9304')->firstOrFail();
        $this->assertSame(self::MARCHE, $stock->marche_id);

        $sansMarche = $this->stock(['marchand_id' => '9305', 'marche_id' => null]);

        $this->withHeaders($this->marchand('9305', '9177'))
            ->putJson('/api/stock/stocks/'.$sansMarche->id, ['prix_vente_kg' => 10])
            ->assertOk()
            ->assertJsonPath('stock.marche_id', '9177');
    }

    public function test_commande_rattacher_marches(): void
    {
        Http::fake([
            '*/interne/marchands/9306' => Http::response(['marchand' => ['id' => '9306', 'marche_id' => '9188', 'statut' => 'actif']]),
            '*/interne/marchands/*' => Http::response(['erreur' => 'Marchand introuvable.', 'code' => 'marchand_introuvable'], 404),
        ]);

        // Isole la commande des stocks de démo sans marché.
        Stock::query()->whereNull('marche_id')->update(['marche_id' => '9199']);

        $a = $this->stock(['marchand_id' => '9306', 'marche_id' => null]);
        $b = $this->stock(['marchand_id' => '9306', 'produit_id' => '9102', 'marche_id' => null]);

        $this->artisan('stocks:rattacher-marches')->assertSuccessful();

        $this->assertSame('9188', $a->fresh()->marche_id);
        $this->assertSame('9188', $b->fresh()->marche_id);

        $this->artisan('stocks:rattacher-marches')
            ->expectsOutput('Tous les stocks sont déjà rattachés à un marché.')
            ->assertSuccessful();
    }
}
