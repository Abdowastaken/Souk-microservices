<?php

namespace Tests\Feature;

use App\Events\CommandeClientEvenement;
use App\Messaging\TraitementEvenements;
use App\Models\CommandeClient;
use App\Models\Panier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

/**
 * SOUK-36 : panier, commande client sur le stock d'un marchand, machine à
 * états, événements échangés avec livraison et décision de stock.
 *
 * stock-ventes et auth-users sont simulés (Http::fake) ; la simulation garde
 * un état (prix, quantités, appels) pour vérifier ce que commandes envoie.
 */
class CommandeClientTest extends TestCase
{
    use DatabaseTransactions;

    private const CLIENT = '7001';

    private const MARCHAND = '7101';

    private const MARCHE = '7201';

    /** @var array<string, array<string, mixed>> Stocks simulés de stock-ventes. */
    private array $stocks = [];

    /** Réponse simulée de la réservation : null = succès. */
    private ?array $refusReservation = null;

    /** Si renseigné, seul ce marchand voit sa réservation refusée. */
    private ?string $refusPourMarchand = null;

    private const AUTRE_MARCHE = '7202';

    /** Si vrai, auth-users et marche ne répondent pas pour les noms d'affichage. */
    private bool $annuairesEnPanne = false;

    /** Fiche interne simulée du marché (marche) : null = 404. */
    private ?array $marcheSimule = [
        'id' => self::MARCHE, 'nom' => 'Marché central de Casablanca', 'adresse' => 'Derb Omar',
        'ville' => 'Casablanca', 'latitude' => 33.5965, 'longitude' => -7.6108, 'statut' => 'actif',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Le conteneur impose CACHE_STORE=file : la limite de 10 validations
        // par minute ne doit pas déborder d'un test sur l'autre.
        config(['cache.default' => 'array']);
        config(['souk.service_token' => 'jeton-service-test', 'souk.frais_livraison_dh' => '10']);
        Event::fake([CommandeClientEvenement::class]);

        $this->stocks = [
            '501' => $this->stockSimule('501', self::MARCHAND, '1', 'Tomate', '9.00', '20.000'),
            '502' => $this->stockSimule('502', self::MARCHAND, '6', 'Orange', '8.50', '10.000'),
            '601' => $this->stockSimule('601', '7102', '4', 'Pomme', '14.00', '5.000'),
            // Même produit, chez un marchand d'un AUTRE marché.
            '701' => [...$this->stockSimule('701', '7103', '1', 'Tomate', '7.00', '30.000'), 'marche_id' => self::AUTRE_MARCHE],
        ];

        Http::fake(function (RequeteHttp $requete) {
            $url = $requete->url();

            if (str_contains($url, '/api/stock/interne/stocks/lot')) {
                $ids = array_map('strval', $requete->data()['stock_ids'] ?? []);

                return Http::response(['stocks' => array_values(array_intersect_key($this->stocks, array_flip($ids)))]);
            }

            if (str_ends_with($url, '/api/stock/interne/reservations-client')) {
                $refuse = $this->refusReservation !== null
                    && ($this->refusPourMarchand === null || $this->refusPourMarchand === (string) $requete->data()['marchand_id']);

                return $refuse
                    ? Http::response($this->refusReservation, 409)
                    : Http::response(['commande_client_id' => (string) $requete->data()['commande_client_id'], 'reservations' => []], 201);
            }

            if (preg_match('#/api/stock/interne/reservations-client/\d+/(liberer|perte)$#', $url) === 1) {
                return Http::response(['reservations' => []]);
            }

            if (str_contains($url, '/interne/marches/')) {
                if ($this->annuairesEnPanne) {
                    return Http::response(['erreur' => 'Service indisponible.'], 503);
                }

                return $this->marcheSimule === null
                    ? Http::response(['erreur' => 'Ressource introuvable.', 'code' => 'ressource_introuvable'], 404)
                    : Http::response(['marche' => $this->marcheSimule]);
            }

            if (preg_match('#/interne/marchands/(\d+)$#', $url, $m) === 1) {
                if ($this->annuairesEnPanne) {
                    return Http::response(['erreur' => 'Service indisponible.'], 500);
                }

                return Http::response(['marchand' => [
                    'id' => $m[1],
                    'prenom' => $m[1] === self::MARCHAND ? 'Youssef' : 'Salma',
                    'nom' => $m[1] === self::MARCHAND ? 'El Amrani' : 'Bennani',
                    'marche_id' => self::MARCHE,
                    'statut' => 'actif',
                ]]);
            }

            if (str_contains($url, '/interne/clients/')) {
                return Http::response(['client' => [
                    'id' => self::CLIENT, 'prenom' => 'Amina', 'nom' => 'Idrissi',
                    'telephone' => '0600000007', 'ville' => 'Casablanca', 'statut' => 'actif',
                ]]);
            }

            return Http::response(['erreur' => 'Route non simulée : '.$url], 500);
        });
    }

    private function stockSimule(string $id, string $marchand, string $produit, string $nom, string $prix, string $quantite): array
    {
        return [
            'id' => $id, 'marchand_id' => $marchand, 'marche_id' => self::MARCHE, 'produit_id' => $produit,
            'produit_nom' => $nom, 'prix_vente_kg' => $prix, 'quantite_kg' => $quantite,
        ];
    }

    private function entetes(string $role, string $id, ?string $marcheId = null): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, ['role' => $role, 'marche_id' => $marcheId, 'statut' => 'actif']));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    private function client(string $id = self::CLIENT): array
    {
        return $this->entetes('client', $id);
    }

    private function marchand(string $id = self::MARCHAND): array
    {
        return $this->entetes('marchand', $id, self::MARCHE);
    }

    private function ajouter(string $stockId, float|string $quantite, string $client = self::CLIENT)
    {
        return $this->withHeaders($this->client($client))
            ->postJson('/api/commandes/client/panier/lignes', ['stock_id' => $stockId, 'quantite_kg' => $quantite]);
    }

    private function validerLivraison(array $surcharge = [], string $client = self::CLIENT)
    {
        return $this->withHeaders($this->client($client))->postJson('/api/commandes/client/panier/valider', array_merge([
            'mode_reception' => 'livraison',
            'telephone_contact' => '0600000007',
            'adresse_livraison' => '12 rue Ibn Battouta',
            'ville' => 'Casablanca',
            'destination_latitude' => 33.5731,
            'destination_longitude' => -7.5898,
            'note' => 'Sonner deux fois',
        ], $surcharge));
    }

    /** Commande validée en livraison (tomate 2 kg + orange 1 kg). */
    private function commandeLivraison(string $client = self::CLIENT): CommandeClient
    {
        $this->ajouter('501', 2, $client)->assertCreated();
        $this->ajouter('502', 1, $client)->assertCreated();
        $id = $this->validerLivraison([], $client)->assertCreated()->json('commande.id');

        return CommandeClient::query()->findOrFail($id);
    }

    private function commandeRetrait(): CommandeClient
    {
        $this->ajouter('501', 1.5)->assertCreated();
        $id = $this->withHeaders($this->client())->postJson('/api/commandes/client/panier/valider', [
            'mode_reception' => 'retrait',
            'telephone_contact' => '0600000007',
        ])->assertCreated()->json('commande.id');

        return CommandeClient::query()->findOrFail($id);
    }

    private function action(CommandeClient $commande, string $action, array $corps = [], ?array $entetes = null)
    {
        return $this->withHeaders($entetes ?? $this->marchand())
            ->postJson('/api/commandes/client/'.$commande->id.'/'.$action, $corps);
    }

    private function appelsStock(string $suffixe): int
    {
        return Http::recorded(fn (RequeteHttp $r) => str_ends_with($r->url(), $suffixe))->count();
    }

    private function evenement(string $type, array $payload): array
    {
        return ['evenement_id' => (string) Str::uuid(), 'type' => $type, 'payload' => $payload];
    }

    private function avancerJusquA(CommandeClient $commande, string $statut): void
    {
        foreach (['accepter' => 'acceptee', 'preparer' => 'en_preparation', 'prete' => null] as $action => $cible) {
            $this->action($commande, $action)->assertOk();

            if ($cible === $statut) {
                return;
            }
        }
    }

    // ------------------------------------------------------------------
    // Panier
    // ------------------------------------------------------------------

    public function test_ajout_cumul_et_prix_relus_jamais_stockes(): void
    {
        $this->ajouter('501', 2)->assertCreated()
            ->assertJsonPath('panier.marchand_id', self::MARCHAND)
            ->assertJsonPath('panier.lignes.0.quantite_kg', '2.000')
            ->assertJsonPath('panier.lignes.0.prix_kg', '9.00')
            ->assertJsonPath('panier.sous_total', '18.00')
            ->assertJsonPath('panier.frais_livraison', '10.00');

        $this->ajouter('501', 1.5)->assertCreated()
            ->assertJsonCount(1, 'panier.lignes')
            ->assertJsonPath('panier.lignes.0.quantite_kg', '3.500');

        // Le marchand change son prix : le panier affiche le nouveau prix.
        $this->stocks['501']['prix_vente_kg'] = '10.00';

        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')->assertOk()
            ->assertJsonPath('panier.lignes.0.prix_kg', '10.00')
            ->assertJsonPath('panier.sous_total', '35.00');

        $this->assertFalse(Schema::hasColumn('lignes_panier', 'prix_kg'));
        $this->assertFalse(Schema::hasColumn('paniers', 'total'));
    }

    public function test_un_panier_accepte_plusieurs_marchands_du_meme_marche(): void
    {
        $this->ajouter('501', 2)->assertCreated()->assertJsonPath('panier.marchand_id', self::MARCHAND);

        // Pomme chez 7102, même marché 7201 : acceptée dans le même panier.
        $panier = $this->ajouter('601', 1)->assertCreated()
            ->assertJsonCount(2, 'panier.lignes')
            ->assertJsonPath('panier.marchand_id', null)
            ->assertJsonPath('panier.marche_id', self::MARCHE)
            ->assertJsonPath('panier.nombre_marchands', 2)
            ->assertJsonPath('panier.lignes.1.marchand_id', '7102')
            ->assertJsonPath('panier.lignes.1.marchand_nom', 'Salma Bennani')
            ->assertJsonPath('panier.marche_nom', 'Marché central de Casablanca')
            ->assertJsonPath('panier.sous_total', '32.00')
            // Une commande, donc une course, par marchand.
            ->assertJsonPath('panier.frais_livraison_par_commande', '10.00')
            ->assertJsonPath('panier.frais_livraison', '20.00')
            ->assertJsonPath('panier.problemes', 0)
            ->json('panier.marchands');

        $this->assertSame([
            ['marchand_id' => self::MARCHAND, 'nombre_articles' => 1, 'sous_total' => '18.00', 'marchand_nom' => 'Youssef El Amrani', 'frais_livraison' => '10.00'],
            ['marchand_id' => '7102', 'nombre_articles' => 1, 'sous_total' => '14.00', 'marchand_nom' => 'Salma Bennani', 'frais_livraison' => '10.00'],
        ], $panier);
    }

    public function test_un_panier_refuse_un_produit_d_un_autre_marche(): void
    {
        $this->ajouter('501', 1)->assertCreated();
        $this->ajouter('601', 1)->assertCreated();

        $this->ajouter('701', 1)->assertStatus(409)
            ->assertJsonPath('code', 'panier_autre_marche')
            ->assertJsonPath('details.marche_panier_id', self::MARCHE)
            ->assertJsonPath('details.marche_produit_id', self::AUTRE_MARCHE);

        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')
            ->assertJsonPath('panier.nombre_articles', 2);

        // Une fois vidé, le panier accepte l'autre marché.
        $this->withHeaders($this->client())->deleteJson('/api/commandes/client/panier')->assertOk()
            ->assertJsonPath('panier.nombre_articles', 0);
        $this->ajouter('701', 1)->assertCreated()->assertJsonPath('panier.marche_id', self::AUTRE_MARCHE);
    }

    public function test_un_stock_sans_marche_ne_se_melange_qu_avec_son_marchand(): void
    {
        // Stock ancien, pas encore rattaché (stocks:rattacher-marches).
        $this->stocks['801'] = [...$this->stockSimule('801', '7104', '6', 'Orange', '8.00', '9.000'), 'marche_id' => null];
        $this->stocks['802'] = [...$this->stockSimule('802', '7104', '4', 'Pomme', '12.00', '9.000'), 'marche_id' => null];

        $this->ajouter('801', 1)->assertCreated();
        $this->ajouter('802', 1)->assertCreated()->assertJsonPath('panier.nombre_marchands', 1);
        $this->ajouter('501', 1)->assertStatus(409)->assertJsonPath('code', 'panier_autre_marche');
    }

    public function test_un_produit_change_de_marche_est_signale_dans_le_panier(): void
    {
        $this->ajouter('501', 1)->assertCreated();
        $this->ajouter('601', 1)->assertCreated();
        $this->stocks['601']['marche_id'] = self::AUTRE_MARCHE;

        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')->assertOk()
            ->assertJsonPath('panier.problemes', 1)
            ->assertJsonPath('panier.lignes.1.valide', false)
            ->assertJsonPath('panier.sous_total', '9.00');

        $this->validerLivraison()->assertUnprocessable()->assertJsonPath('code', 'stock_introuvable');
    }

    public function test_modification_retrait_et_vidage(): void
    {
        $this->ajouter('501', 2)->assertCreated();
        $this->ajouter('502', 1)->assertCreated();

        $this->withHeaders($this->client())->putJson('/api/commandes/client/panier/lignes/501', ['quantite_kg' => 4.5])
            ->assertOk()->assertJsonPath('panier.lignes.0.quantite_kg', '4.500');

        $this->withHeaders($this->client())->putJson('/api/commandes/client/panier/lignes/999', ['quantite_kg' => 1])
            ->assertNotFound()->assertJsonPath('code', 'ligne_panier_introuvable');

        $this->withHeaders($this->client())->putJson('/api/commandes/client/panier/lignes/501', ['quantite_kg' => 0])
            ->assertUnprocessable()->assertJsonPath('code', 'validation');

        $this->withHeaders($this->client())->deleteJson('/api/commandes/client/panier/lignes/502')
            ->assertOk()->assertJsonCount(1, 'panier.lignes');

        $this->withHeaders($this->client())->deleteJson('/api/commandes/client/panier/lignes/501')
            ->assertOk()->assertJsonPath('panier.marchand_id', null);

        $this->assertNull(Panier::query()->where('client_id', self::CLIENT)->value('marchand_id'));
    }

    public function test_quantite_superieure_au_stock_refusee(): void
    {
        $this->ajouter('502', 10.5)->assertStatus(409)
            ->assertJsonPath('code', 'stock_insuffisant')
            ->assertJsonPath('details.0.disponible_kg', '10.000');

        $this->ajouter('999', 1)->assertUnprocessable()->assertJsonPath('code', 'stock_introuvable');
    }

    public function test_le_panier_est_reserve_au_client(): void
    {
        foreach (['marchand', 'fournisseur', 'livreur', 'admin', 'responsable'] as $role) {
            $this->withHeaders($this->entetes($role, '7900', self::MARCHE))
                ->getJson('/api/commandes/client/panier')
                ->assertForbidden();
        }

        $this->flushHeaders()->getJson('/api/commandes/client/panier')->assertUnauthorized();
    }

    // ------------------------------------------------------------------
    // Validation
    // ------------------------------------------------------------------

    public function test_validation_livraison_cree_une_commande_et_vide_le_panier(): void
    {
        $commande = $this->commandeLivraison();

        $this->assertSame('en_attente', $commande->statut);
        $this->assertSame(self::MARCHAND, $commande->marchand_id);
        $this->assertSame(self::MARCHE, $commande->marche_id);
        $this->assertSame('Idrissi', $commande->client_nom);
        $this->assertSame('Amina', $commande->client_prenom);
        $this->assertSame('10.00', (string) $commande->frais_livraison);
        // 2 kg x 9.00 + 1 kg x 8.50 + 10 de frais.
        $this->assertSame('36.50', (string) $commande->montant_total);
        $this->assertSame('33.573100', (string) $commande->destination_latitude);
        $this->assertSame('-7.589800', (string) $commande->destination_longitude);
        $this->assertNull($commande->livraison_etape);
        $this->assertSame(2, $commande->lignes()->count());
        $this->assertSame('9.00', (string) $commande->lignes()->where('stock_id', '501')->value('prix_kg'));
        $this->assertSame(['en_attente'], $commande->historique()->pluck('statut')->all());

        $reservation = Http::recorded(fn (RequeteHttp $r) => str_ends_with($r->url(), '/reservations-client'))->first()[0];
        $this->assertSame((string) $commande->id, (string) $reservation->data()['commande_client_id']);
        $this->assertSame(self::MARCHAND, (string) $reservation->data()['marchand_id']);
        $this->assertCount(2, $reservation->data()['lignes']);

        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')
            ->assertJsonPath('panier.nombre_articles', 0);

        $this->withHeaders($this->client())->getJson('/api/commandes/client/'.$commande->id)->assertOk()
            ->assertJsonPath('commande.sous_total', '26.50')
            ->assertJsonPath('commande.marchand_nom', 'Youssef El Amrani')
            ->assertJsonPath('commande.marche_nom', 'Marché central de Casablanca')
            ->assertJsonPath('commande.actions', ['annuler'])
            ->assertJsonPath('commande.historique.0.statut', 'en_attente');
    }

    public function test_noms_marchand_et_marche_absents_si_les_annuaires_sont_en_panne(): void
    {
        $this->annuairesEnPanne = true;

        $this->withHeaders($this->client())->postJson('/api/commandes/client/panier/lignes', [
            'stock_id' => '501', 'quantite_kg' => 1,
        ])->assertCreated()
            ->assertJsonPath('panier.marchand_nom', null)
            ->assertJsonPath('panier.marche_nom', null)
            ->assertJsonPath('panier.marchands.0.marchand_nom', null)
            ->assertJsonPath('panier.lignes.0.marchand_nom', null);

        $commande = $this->commandeLivraison();

        $this->withHeaders($this->client())->getJson('/api/commandes/client/'.$commande->id)
            ->assertOk()
            ->assertJsonPath('commande.marchand_nom', null)
            ->assertJsonPath('commande.marche_nom', null);

        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')
            ->assertOk()
            ->assertJsonPath('panier.marchand_nom', null)
            ->assertJsonPath('panier.marche_nom', null);
    }

    public function test_validation_d_un_panier_multi_marchands_cree_une_commande_par_marchand(): void
    {
        $this->ajouter('501', 2)->assertCreated();
        $this->ajouter('502', 1)->assertCreated();
        $this->ajouter('601', 1.5)->assertCreated();
        $avant = CommandeClient::query()->count();

        $reponse = $this->validerLivraison()->assertCreated()
            ->assertJsonCount(2, 'commandes')
            ->assertJsonPath('commande.id', fn ($id) => $id !== null);

        $this->assertSame($avant + 2, CommandeClient::query()->count());
        $ids = array_column($reponse->json('commandes'), 'id');
        $this->assertSame($reponse->json('commande.id'), $ids[0]);

        $commandes = CommandeClient::query()->whereIn('id', $ids)->get()->keyBy('marchand_id');
        $this->assertEqualsCanonicalizing([self::MARCHAND, '7102'], $commandes->keys()->all());

        // Tomate 2 x 9 + orange 1 x 8.50 + 10 de frais chez 7101 ; pomme 1.5 x 14 + 10 chez 7102.
        $this->assertSame('36.50', (string) $commandes[self::MARCHAND]->montant_total);
        $this->assertSame('31.00', (string) $commandes['7102']->montant_total);

        foreach ($commandes as $commande) {
            $this->assertSame(self::MARCHE, $commande->marche_id);
            $this->assertSame('10.00', (string) $commande->frais_livraison);
            $this->assertSame('12 rue Ibn Battouta', $commande->adresse_livraison);
            $this->assertSame('33.573100', (string) $commande->destination_latitude);
            $this->assertSame(['en_attente'], $commande->historique()->pluck('statut')->all());
        }

        $this->assertSame(2, $commandes[self::MARCHAND]->lignes()->count());
        $this->assertSame(['601'], $commandes['7102']->lignes()->pluck('stock_id')->map(fn ($id) => (string) $id)->all());

        // Une réservation par commande, chacune pour son seul marchand.
        $reservations = Http::recorded(fn (RequeteHttp $r) => str_ends_with($r->url(), '/reservations-client'))
            ->map(fn (array $paire) => $paire[0]->data());
        $this->assertCount(2, $reservations);

        foreach ($reservations as $donnees) {
            $commande = CommandeClient::query()->findOrFail($donnees['commande_client_id']);
            $this->assertSame((string) $commande->marchand_id, (string) $donnees['marchand_id']);
            $this->assertCount($commande->lignes()->count(), $donnees['lignes']);
        }

        // Chaque marchand ne voit que sa commande.
        $this->withHeaders($this->marchand('7102'))->getJson('/api/commandes/client/'.$commandes[self::MARCHAND]->id)->assertForbidden();
        $this->withHeaders($this->marchand('7102'))->getJson('/api/commandes/client/'.$commandes['7102']->id)->assertOk();

        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')->assertJsonPath('panier.nombre_articles', 0);
    }

    public function test_validation_multi_marchands_tout_ou_rien(): void
    {
        $this->ajouter('501', 2)->assertCreated();
        $this->ajouter('601', 1)->assertCreated();
        $avant = CommandeClient::query()->count();

        // La réservation du second marchand échoue : la première est libérée.
        $this->refusPourMarchand = '7102';
        $this->refusReservation = [
            'erreur' => 'Stock insuffisant : Pomme (demandé 1.000 kg, disponible 0.000 kg).',
            'code' => 'stock_insuffisant',
            'details' => [['stock_id' => '601', 'produit_nom' => 'Pomme', 'demande_kg' => '1.000', 'disponible_kg' => '0.000']],
        ];

        $this->validerLivraison()->assertStatus(409)->assertJsonPath('code', 'stock_insuffisant');

        $this->assertSame($avant, CommandeClient::query()->count());
        $this->assertSame(2, $this->appelsStock('/reservations-client'));
        $this->assertSame(1, $this->appelsStock('/liberer'));
        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')->assertJsonPath('panier.nombre_articles', 2);
    }

    public function test_validation_retrait_multi_marchands_sans_frais(): void
    {
        $this->ajouter('501', 1)->assertCreated();
        $this->ajouter('601', 1)->assertCreated();

        $commandes = $this->withHeaders($this->client())->postJson('/api/commandes/client/panier/valider', [
            'mode_reception' => 'retrait',
            'telephone_contact' => '0600000007',
        ])->assertCreated()->assertJsonCount(2, 'commandes')->json('commandes');

        $this->assertSame(['9.00', '14.00'], array_column($commandes, 'montant_total'));
        $this->assertSame(['0.00', '0.00'], array_column($commandes, 'frais_livraison'));
    }

    public function test_validation_retrait_sans_frais(): void
    {
        $commande = $this->commandeRetrait();

        $this->assertSame('retrait', $commande->mode_reception);
        $this->assertSame('0.00', (string) $commande->frais_livraison);
        $this->assertSame('13.50', (string) $commande->montant_total);
        $this->assertNull($commande->adresse_livraison);
    }

    public function test_validation_stock_insuffisant_409_et_rien_n_est_cree(): void
    {
        $this->ajouter('501', 2)->assertCreated();
        $avant = CommandeClient::query()->count();

        $this->refusReservation = [
            'erreur' => 'Stock insuffisant : Tomate (demandé 2.000 kg, disponible 1.000 kg).',
            'code' => 'stock_insuffisant',
            'details' => [['stock_id' => '501', 'produit_nom' => 'Tomate', 'demande_kg' => '2.000', 'disponible_kg' => '1.000']],
        ];

        $this->validerLivraison()->assertStatus(409)
            ->assertJsonPath('code', 'stock_insuffisant')
            ->assertJsonPath('details.0.disponible_kg', '1.000');

        $this->assertSame($avant, CommandeClient::query()->count());
        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')->assertJsonPath('panier.nombre_articles', 1);
        $this->assertSame(0, $this->appelsStock('/liberer'));
    }

    public function test_livraison_sans_adresse_ni_ville_422(): void
    {
        $this->ajouter('501', 1)->assertCreated();

        $this->validerLivraison(['adresse_livraison' => null, 'ville' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation')
            ->assertJsonPath('details.adresse_livraison.0', 'L’adresse de livraison est obligatoire.')
            ->assertJsonPath('details.ville.0', 'La ville de livraison est obligatoire.');

        $this->validerLivraison(['mode_reception' => 'drone'])->assertUnprocessable()
            ->assertJsonValidationErrors(['mode_reception'], 'details');

        // Repère de destination obligatoire pour une livraison.
        $this->validerLivraison(['destination_latitude' => null, 'destination_longitude' => null])
            ->assertUnprocessable()
            ->assertJsonPath('details.destination_latitude.0', 'Placez le repère de livraison sur la carte.')
            ->assertJsonPath('details.destination_longitude.0', 'Placez le repère de livraison sur la carte.');

        $this->withHeaders($this->client())->postJson('/api/commandes/client/panier/valider', [])
            ->assertUnprocessable();
    }

    public function test_panier_vide_422(): void
    {
        $this->validerLivraison()->assertUnprocessable()->assertJsonPath('code', 'panier_vide');
    }

    public function test_compensation_si_l_ecriture_echoue_apres_la_reservation(): void
    {
        // Nom de produit trop long pour lignes_commande_client.produit_nom
        // (VARCHAR 100) : l'insertion échoue APRÈS la réservation.
        $this->stocks['501']['produit_nom'] = str_repeat('T', 150);
        $this->ajouter('501', 1)->assertCreated();
        $avant = CommandeClient::query()->count();

        $this->validerLivraison()->assertStatus(500);

        $this->assertSame($avant, CommandeClient::query()->count());
        $this->assertSame(1, $this->appelsStock('/reservations-client'));
        $this->assertSame(1, $this->appelsStock('/liberer'));
        $this->withHeaders($this->client())->getJson('/api/commandes/client/panier')->assertJsonPath('panier.nombre_articles', 1);
    }

    // ------------------------------------------------------------------
    // Périmètre
    // ------------------------------------------------------------------

    public function test_perimetre_client_marchand_responsable_admin(): void
    {
        $mienne = $this->commandeLivraison();
        $autre = $this->commandeLivraison('7002');
        CommandeClient::query()->whereKey($autre->id)->update(['marchand_id' => '7102', 'marche_id' => '7299']);

        $this->withHeaders($this->client())->getJson('/api/commandes/client')->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('commandes.0.id', (string) $mienne->id);
        $this->withHeaders($this->client())->getJson('/api/commandes/client/'.$autre->id)
            ->assertForbidden()->assertJsonPath('code', 'acces_refuse');

        $this->withHeaders($this->marchand())->getJson('/api/commandes/client/recues')->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('commandes.0.id', (string) $mienne->id)
            ->assertJsonPath('commandes.0.client_nom', 'Idrissi');
        $this->withHeaders($this->marchand())->getJson('/api/commandes/client/'.$autre->id)->assertForbidden();
        $this->action($autre, 'accepter')->assertForbidden();

        $responsable = $this->entetes('responsable', '7300', self::MARCHE);
        $this->withHeaders($responsable)->getJson('/api/commandes/client')->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('commandes.0.actions', []);
        $this->withHeaders($responsable)->getJson('/api/commandes/client/'.$mienne->id)->assertOk();
        $this->withHeaders($responsable)->getJson('/api/commandes/client/'.$autre->id)->assertForbidden();
        $this->action($mienne, 'accepter', [], $responsable)->assertForbidden();

        $admin = $this->entetes('admin', '7400');
        $this->withHeaders($admin)->getJson('/api/commandes/client/'.$autre->id)->assertOk();
        $this->action($mienne, 'accepter', [], $admin)->assertForbidden();

        foreach (['fournisseur', 'livreur'] as $role) {
            $this->withHeaders($this->entetes($role, '7500'))->getJson('/api/commandes/client')->assertForbidden();
            $this->withHeaders($this->entetes($role, '7500'))->getJson('/api/commandes/client/'.$mienne->id)->assertForbidden();
        }

        $this->withHeaders($this->marchand())->getJson('/api/commandes/client')->assertForbidden();
        $this->withHeaders($this->client())->getJson('/api/commandes/client/recues')->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Machine à états
    // ------------------------------------------------------------------

    public function test_parcours_retrait_complet(): void
    {
        $commande = $this->commandeRetrait();

        $this->action($commande, 'accepter')->assertOk()->assertJsonPath('commande.statut', 'acceptee');
        $this->action($commande, 'preparer')->assertOk()->assertJsonPath('commande.statut', 'en_preparation');
        $this->action($commande, 'prete')->assertOk()
            ->assertJsonPath('commande.statut', 'prete_a_recuperer')
            ->assertJsonPath('commande.actions', ['retrait_effectue', 'annuler']);
        $this->action($commande, 'retrait-effectue')->assertOk()
            ->assertJsonPath('commande.statut', 'retiree')
            ->assertJsonPath('commande.statut_paiement', 'paye')
            ->assertJsonPath('commande.terminee', true)
            ->assertJsonPath('commande.actions', []);

        $this->assertSame(
            ['en_attente', 'acceptee', 'en_preparation', 'prete_a_recuperer', 'retiree'],
            $commande->historique()->pluck('statut')->all(),
        );

        Event::assertNotDispatched(CommandeClientEvenement::class, fn ($e) => $e->type() === 'commande.prete_a_livrer');
        Event::assertDispatched(CommandeClientEvenement::class, fn ($e) => $e->type() === 'commande.client.terminee'
            && $e->payload()['commande_id'] === (string) $commande->id
            && $e->payload()['lignes'][0]['stock_id'] === '501'
            && $e->payload()['lignes'][0]['prix_kg'] === '9.00');
        $this->assertSame(0, $this->appelsStock('/liberer'));
    }

    public function test_parcours_livraison_jusqu_a_prete_a_livrer_publie_le_contrat_de_livraison(): void
    {
        $commande = $this->commandeLivraison();
        $this->avancerJusquA($commande, 'prete_a_livrer');

        $this->assertSame('prete_a_livrer', $commande->fresh()->statut);

        $publies = Event::dispatched(CommandeClientEvenement::class, fn ($e) => $e->type() === 'commande.prete_a_livrer')->values();
        $this->assertCount(1, $publies);
        $payload = $publies[0][0]->payload();

        $this->assertContratLivraison($payload);
        $this->assertSame((string) $commande->id, $payload['commande_id']);
        $this->assertSame(self::CLIENT, $payload['client_id']);
        $this->assertSame('Idrissi', $payload['client_nom']);
        $this->assertSame('Amina', $payload['client_prenom']);
        $this->assertSame(self::MARCHAND, $payload['marchand_id']);
        $this->assertSame(self::MARCHE, $payload['marche_id']);
        $this->assertSame('12 rue Ibn Battouta', $payload['adresse']);
        $this->assertSame('Casablanca', $payload['ville']);
        $this->assertSame('0600000007', $payload['telephone_client']);
        $this->assertSame('36.50', $payload['montant_total']);
        $this->assertCount(2, $payload['lignes']);

        // Champs du dispatch : destination, frais, note et point de départ (fiche interne du marché).
        $this->assertSame(33.5731, $payload['destination_latitude']);
        $this->assertSame(-7.5898, $payload['destination_longitude']);
        $this->assertSame('10.00', $payload['frais_livraison']);
        $this->assertSame('Sonner deux fois', $payload['note']);
        $this->assertSame('Marché central de Casablanca', $payload['marche_nom']);
        $this->assertSame('Casablanca', $payload['marche_ville']);
        $this->assertSame(33.5965, $payload['marche_latitude']);
        $this->assertSame(-7.6108, $payload['marche_longitude']);
        $this->assertSame('recherche', $commande->fresh()->livraison_etape);
    }

    public function test_destination_hors_maroc_ou_hors_bornes_422(): void
    {
        $this->ajouter('501', 1)->assertCreated();

        // Paris : coordonnées valides mais hors du Maroc.
        $this->validerLivraison(['destination_latitude' => 48.8566, 'destination_longitude' => 2.3522])
            ->assertUnprocessable()
            ->assertJsonPath('details.destination_latitude.0', 'La destination doit se trouver au Maroc.');

        $this->validerLivraison(['destination_latitude' => 95, 'destination_longitude' => -7.6])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destination_latitude'], 'details');

        $this->validerLivraison(['destination_latitude' => 33.5, 'destination_longitude' => 'est'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destination_longitude'], 'details');

        // Un retrait n'a pas besoin de destination.
        $this->withHeaders($this->client())->postJson('/api/commandes/client/panier/valider', [
            'mode_reception' => 'retrait', 'telephone_contact' => '0600000007',
        ])->assertCreated()->assertJsonPath('commande.destination_latitude', null);
    }

    public function test_pret_a_livrer_refuse_si_le_marche_n_a_pas_de_coordonnees(): void
    {
        $commande = $this->commandeLivraison();
        $this->action($commande, 'accepter')->assertOk();
        $this->action($commande, 'preparer')->assertOk();

        $this->marcheSimule['latitude'] = null;
        $this->marcheSimule['longitude'] = null;

        $this->action($commande, 'prete')->assertStatus(409)->assertJsonPath('code', 'marche_sans_coordonnees');
        $this->assertSame('en_preparation', $commande->fresh()->statut);
        Event::assertNotDispatched(CommandeClientEvenement::class, fn ($e) => $e->type() === 'commande.prete_a_livrer');

        // Marché introuvable : même refus.
        $this->marcheSimule = null;
        $this->action($commande, 'prete')->assertStatus(409)->assertJsonPath('code', 'marche_sans_coordonnees');

        // Un retrait ne consulte pas le marché.
        $retrait = $this->commandeRetrait();
        $this->avancerJusquA($retrait, 'prete_a_recuperer');
        $this->assertSame('prete_a_recuperer', $retrait->fresh()->statut);
    }

    /**
     * Test de contrat : mêmes règles que validerPayload() du consommateur de
     * services/livraison (TraitementEvenements, branche feat/sprint2-livraison).
     *
     * @param  array<string, mixed>  $payload
     */
    private function assertContratLivraison(array $payload): void
    {
        $this->assertSame('livraison', $payload['mode_livraison'] ?? null, 'mode_livraison doit valoir « livraison »');

        foreach (['commande_id', 'client_id', 'marchand_id'] as $champ) {
            $this->assertMatchesRegularExpression('/^[1-9]\d*$/', (string) ($payload[$champ] ?? ''), $champ.' : identifiant');
        }

        if (($payload['marche_id'] ?? null) !== null) {
            $this->assertMatchesRegularExpression('/^[1-9]\d*$/', (string) $payload['marche_id']);
        }

        foreach (['adresse' => 255, 'ville' => 100, 'telephone_client' => 30] as $champ => $max) {
            $this->assertIsString($payload[$champ] ?? null, $champ.' : chaîne obligatoire');
            $this->assertNotSame('', trim($payload[$champ]), $champ.' : non vide');
            $this->assertLessThanOrEqual($max, mb_strlen($payload[$champ]), $champ.' : longueur');
        }

        foreach (['client_nom', 'client_prenom'] as $champ) {
            $this->assertTrue($payload[$champ] === null || (is_string($payload[$champ]) && mb_strlen($payload[$champ]) <= 100));
        }

        if (($payload['date_souhaitee'] ?? null) !== null) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $payload['date_souhaitee']);
        }

        $this->assertTrue(is_numeric($payload['montant_total']) && bccomp((string) $payload['montant_total'], '0', 2) >= 0);
        $this->assertIsArray($payload['lignes']);

        foreach ($payload['lignes'] as $ligne) {
            $this->assertIsArray($ligne);
            $this->assertArrayHasKey('produit_nom', $ligne);
            $this->assertArrayHasKey('quantite_kg', $ligne);
            $this->assertArrayHasKey('prix_kg', $ligne);
        }
    }

    public function test_transitions_invalides_409(): void
    {
        $commande = $this->commandeLivraison();

        $this->action($commande, 'preparer')->assertStatus(409)->assertJsonPath('code', 'transition_invalide');
        $this->action($commande, 'prete')->assertStatus(409);
        $this->action($commande, 'retrait-effectue')->assertStatus(409);

        $this->avancerJusquA($commande, 'prete_a_livrer');

        // Une commande en livraison ne passe jamais par « retrait effectué ».
        $this->action($commande, 'retrait-effectue')->assertStatus(409)->assertJsonPath('code', 'transition_invalide');
        $this->action($commande, 'accepter')->assertStatus(409);

        // Le client ne peut plus annuler après l'acceptation.
        $this->action($commande, 'annuler', [], $this->client())->assertStatus(409)->assertJsonPath('code', 'transition_invalide');

        $this->action($commande, 'refuser')->assertUnprocessable()->assertJsonValidationErrors(['motif'], 'details');
    }

    public function test_refus_remet_le_stock_en_vente_une_seule_fois(): void
    {
        $commande = $this->commandeLivraison();

        $this->action($commande, 'refuser', ['motif' => 'Rupture sur les oranges'])->assertOk()
            ->assertJsonPath('commande.statut', 'refusee')
            ->assertJsonPath('commande.motif', 'Rupture sur les oranges')
            ->assertJsonPath('commande.decision_stock', 'non_applicable');
        $this->action($commande, 'refuser', ['motif' => 'Encore'])->assertStatus(409);

        $this->assertSame(1, $this->appelsStock('/reservations-client/'.$commande->id.'/liberer'));
    }

    public function test_annulation_client_puis_marchand_remettent_le_stock_en_vente(): void
    {
        $parClient = $this->commandeLivraison();
        $this->action($parClient, 'annuler', [], $this->client())->assertOk()->assertJsonPath('commande.statut', 'annulee');
        $this->action($parClient, 'annuler', [], $this->client())->assertStatus(409);
        $this->assertSame(1, $this->appelsStock('/reservations-client/'.$parClient->id.'/liberer'));

        $parMarchand = $this->commandeLivraison();
        $this->avancerJusquA($parMarchand, 'prete_a_livrer');

        $this->action($parMarchand, 'annuler')->assertUnprocessable()->assertJsonValidationErrors(['motif'], 'details');
        $this->action($parMarchand, 'annuler', ['motif' => 'Client a appelé pour annuler'])->assertOk()
            ->assertJsonPath('commande.statut', 'annulee');
        $this->assertSame(1, $this->appelsStock('/reservations-client/'.$parMarchand->id.'/liberer'));

        // livraison annule la mission à partir de ce message : client_id et marchand_id sont présents.
        Event::assertDispatched(CommandeClientEvenement::class, fn ($e) => $e->type() === 'commande.client.annulee'
            && $e->payload()['commande_id'] === (string) $parMarchand->id
            && $e->payload()['client_id'] === self::CLIENT
            && $e->payload()['marchand_id'] === self::MARCHAND
            && $e->payload()['statut_precedent'] === 'prete_a_livrer');
    }

    public function test_annulation_marchand_impossible_une_fois_en_livraison(): void
    {
        $commande = $this->commandeLivraison();
        $this->avancerJusquA($commande, 'prete_a_livrer');
        CommandeClient::query()->whereKey($commande->id)->update(['statut' => 'en_livraison']);

        $this->action($commande, 'annuler', ['motif' => 'Trop tard'])->assertStatus(409)->assertJsonPath('code', 'transition_invalide');
        $this->assertSame(0, $this->appelsStock('/reservations-client/'.$commande->id.'/liberer'));
    }

    // ------------------------------------------------------------------
    // Événements du microservice livraison
    // ------------------------------------------------------------------

    public function test_livraison_livree_termine_la_commande_et_le_rejeu_est_sans_effet(): void
    {
        $commande = $this->commandeLivraison();
        $this->avancerJusquA($commande, 'prete_a_livrer');

        $enveloppe = $this->evenement('livraison.livree', [
            'livraison_id' => '55', 'commande_id' => (string) $commande->id, 'livreur_id' => '82', 'date_reelle' => now()->toDateString(),
        ]);

        $traitement = app(TraitementEvenements::class);
        $this->assertSame('traite', $traitement->traiter($enveloppe));
        $this->assertSame('deja_traite', $traitement->traiter($enveloppe));

        $commande->refresh();
        $this->assertSame('livree', $commande->statut);
        $this->assertSame('paye', $commande->statut_paiement);
        $this->assertSame(1, $commande->historique()->where('statut', 'livree')->where('acteur_role', 'systeme')->count());

        $terminees = Event::dispatched(CommandeClientEvenement::class, fn ($e) => $e->type() === 'commande.client.terminee')->values();
        $this->assertCount(1, $terminees);
        $this->assertSame(self::MARCHAND, $terminees[0][0]->payload()['marchand_id']);
        $this->assertCount(2, $terminees[0][0]->payload()['lignes']);

        // Un second message (autre evenement_id) ne fait pas reculer ni doubler.
        $this->assertSame('ignore', $traitement->traiter($this->evenement('livraison.livree', ['commande_id' => (string) $commande->id])));
        $this->assertCount(1, Event::dispatched(CommandeClientEvenement::class, fn ($e) => $e->type() === 'commande.client.terminee'));
    }

    public function test_livraison_echouee_demande_une_decision_sans_remettre_le_stock(): void
    {
        $commande = $this->commandeLivraison();
        $this->avancerJusquA($commande, 'prete_a_livrer');

        $resultat = app(TraitementEvenements::class)->traiter($this->evenement('livraison.echouee', [
            'livraison_id' => '56', 'commande_id' => (string) $commande->id, 'livreur_id' => '82', 'motif' => 'Client injoignable',
        ]));

        $this->assertSame('traite', $resultat);
        $commande->refresh();
        $this->assertSame('annulee', $commande->statut);
        $this->assertSame('Client injoignable', $commande->motif);
        $this->assertSame('en_attente', $commande->decision_stock);
        $this->assertSame(0, $this->appelsStock('/liberer'));
        $this->assertSame(0, $this->appelsStock('/perte'));

        Event::assertDispatched(CommandeClientEvenement::class, fn ($e) => $e->type() === 'commande.client.echouee'
            && $e->payload()['decision_stock'] === 'en_attente');

        $this->withHeaders($this->marchand())->getJson('/api/commandes/client/recues?decision_stock=en_attente')->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('commandes.0.decision_stock_requise', true)
            ->assertJsonPath('commandes.0.terminee', false)
            ->assertJsonPath('commandes.0.actions', ['decision_stock']);
    }

    public function test_etapes_de_livraison_suivies_sans_position_et_sans_doublon(): void
    {
        $commande = $this->commandeLivraison();
        $this->avancerJusquA($commande, 'prete_a_livrer');
        $traitement = app(TraitementEvenements::class);
        $base = ['livraison_id' => '57', 'commande_id' => (string) $commande->id, 'client_id' => self::CLIENT, 'marchand_id' => self::MARCHAND];

        $this->assertSame('traite', $traitement->traiter($this->evenement('livraison.sans_livreur', $base + ['livreur_id' => null])));
        $this->assertSame('sans_livreur', $commande->fresh()->livraison_etape);

        $this->assertSame('traite', $traitement->traiter($this->evenement('livraison.recherche_relancee', $base + ['livreur_id' => null])));
        $this->assertSame('recherche', $commande->fresh()->livraison_etape);

        $acceptee = $this->evenement('livraison.acceptee', $base + ['livreur_id' => '82']);
        $this->assertSame('traite', $traitement->traiter($acceptee));
        $this->assertSame('deja_traite', $traitement->traiter($acceptee));
        $this->assertSame('vers_marche', $commande->fresh()->livraison_etape);
        $this->assertSame('prete_a_livrer', $commande->fresh()->statut);

        // Le livreur a récupéré la commande : en_livraison, l'annulation du marchand est refusée.
        $this->assertSame('traite', $traitement->traiter($this->evenement('livraison.demarree', $base + ['livreur_id' => '82'])));
        $commande->refresh();
        $this->assertSame('en_livraison', $commande->statut);
        $this->assertSame('vers_client', $commande->livraison_etape);
        $this->assertSame(1, $commande->historique()->where('statut', 'en_livraison')->where('acteur_role', 'systeme')->count());
        $this->action($commande, 'annuler', ['motif' => 'Trop tard'])->assertStatus(409);

        $proche = $this->evenement('livraison.proche', $base + ['livreur_id' => '82']);
        $this->assertSame('traite', $traitement->traiter($proche));
        $this->assertSame('deja_traite', $traitement->traiter($proche));
        $this->assertSame('arrive', $commande->fresh()->livraison_etape);

        // Message tardif : une étape antérieure ne fait pas reculer la commande.
        $this->assertSame('ignore', $traitement->traiter($this->evenement('livraison.sans_livreur', $base)));
        $this->assertSame('arrive', $commande->fresh()->livraison_etape);

        // Le client voit l'étape, jamais une position de livreur.
        $reponse = $this->withHeaders($this->client())->getJson('/api/commandes/client/'.$commande->id)->assertOk()
            ->assertJsonPath('commande.livraison_etape', 'arrive');
        $this->assertStringNotContainsString('livreur_latitude', $reponse->getContent());
        $this->assertStringNotContainsString('position', $reponse->getContent());
    }

    public function test_evenements_inconnus_ou_commande_inconnue_ignores(): void
    {
        $traitement = app(TraitementEvenements::class);

        $this->assertSame('ignore', $traitement->traiter($this->evenement('livraison.inconnu', ['commande_id' => '1'])));
        $this->assertSame('ignore', $traitement->traiter($this->evenement('livraison.acceptee', ['commande_id' => '987654321'])));
        $this->assertSame('ignore', $traitement->traiter($this->evenement('livraison.livree', ['commande_id' => '987654321'])));

        $this->expectException(\InvalidArgumentException::class);
        $traitement->traiter($this->evenement('livraison.livree', ['commande_id' => 'abc']));
    }

    // ------------------------------------------------------------------
    // Décision de stock
    // ------------------------------------------------------------------

    private function commandeEchouee(): CommandeClient
    {
        $commande = $this->commandeLivraison();
        $this->avancerJusquA($commande, 'prete_a_livrer');
        app(TraitementEvenements::class)->traiter($this->evenement('livraison.echouee', [
            'commande_id' => (string) $commande->id, 'motif' => 'Client absent',
        ]));

        return $commande->fresh();
    }

    public function test_decision_remettre_en_stock_une_seule_fois(): void
    {
        $commande = $this->commandeEchouee();

        $this->action($commande, 'decision-stock', ['decision' => 'remettre_en_stock'])->assertOk()
            ->assertJsonPath('commande.decision_stock', 'remis_en_stock')
            ->assertJsonPath('commande.decision_stock_requise', false)
            ->assertJsonPath('commande.terminee', true);

        $this->action($commande, 'decision-stock', ['decision' => 'perte'])->assertStatus(409)
            ->assertJsonPath('code', 'decision_deja_prise');
        $this->action($commande, 'decision-stock', ['decision' => 'remettre_en_stock'])->assertStatus(409);

        $this->assertSame(1, $this->appelsStock('/reservations-client/'.$commande->id.'/liberer'));
        $this->assertSame(0, $this->appelsStock('/perte'));
        $this->assertNotNull($commande->fresh()->decision_stock_le);
        $this->assertSame(1, $commande->historique()->where('motif', 'like', 'Décision de stock%')->count());
    }

    public function test_decision_perte_appelle_l_endpoint_perte(): void
    {
        $commande = $this->commandeEchouee();

        $this->action($commande, 'decision-stock', ['decision' => 'perte'])->assertOk()
            ->assertJsonPath('commande.decision_stock', 'perte');

        $this->assertSame(1, $this->appelsStock('/reservations-client/'.$commande->id.'/perte'));
        $this->assertSame(0, $this->appelsStock('/liberer'));
    }

    public function test_decision_stock_autre_marchand_et_non_applicable(): void
    {
        $echouee = $this->commandeEchouee();

        $this->action($echouee, 'decision-stock', ['decision' => 'perte'], $this->marchand('7102'))
            ->assertForbidden()->assertJsonPath('code', 'acces_refuse');
        $this->action($echouee, 'decision-stock', ['decision' => 'perte'], $this->client())->assertForbidden();
        $this->action($echouee, 'decision-stock', ['decision' => 'jeter'])->assertUnprocessable();

        $normale = $this->commandeRetrait();
        $this->action($normale, 'decision-stock', ['decision' => 'remettre_en_stock'])->assertStatus(409)
            ->assertJsonPath('code', 'decision_non_applicable');
    }
}
