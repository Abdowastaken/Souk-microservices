<?php

namespace Tests\Feature;

use App\Events\LivraisonEchouee;
use App\Events\LivraisonLivree;
use App\Messaging\TraitementEvenements;
use App\Models\Livraison;
use App\Models\LivraisonHistorique;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class LivraisonTest extends TestCase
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

    private function mission(array $attributs = []): Livraison
    {
        return Livraison::create(array_merge([
            'commande_id' => '9001',
            'client_id' => '300',
            'client_nom' => 'Alaoui',
            'client_prenom' => 'Yasmine',
            'marchand_id' => '10',
            'marche_id' => '1',
            'livreur_id' => null,
            'mode_livraison' => 'livraison',
            'adresse' => '12 rue de la Liberte',
            'ville' => 'Oujda',
            'telephone_client' => '0600000099',
            'montant_total' => '120.50',
            'lignes_json' => [[
                'produit_id' => '3',
                'produit_nom' => 'Tomate',
                'quantite_kg' => '10.000',
                'prix_kg' => '7.50',
            ]],
            'statut' => 'a_affecter',
        ], $attributs));
    }

    private function enveloppe(array $payload, ?string $evenementId = null): array
    {
        return [
            'evenement_id' => $evenementId ?? (string) Str::uuid(),
            'type' => 'commande.prete_a_livrer',
            'survenu_le' => now()->toIso8601String(),
            'correlation_id' => (string) Str::uuid(),
            'payload' => array_merge([
                'commande_id' => '9001',
                'client_id' => '300',
                'client_nom' => 'Alaoui',
                'client_prenom' => 'Yasmine',
                'marchand_id' => '10',
                'marche_id' => '1',
                'mode_livraison' => 'livraison',
                'adresse' => '12 rue de la Liberte',
                'ville' => 'Oujda',
                'telephone_client' => '0600000099',
                'montant_total' => '120.50',
                'lignes' => [[
                    'produit_id' => '3',
                    'produit_nom' => 'Tomate',
                    'quantite_kg' => '10.000',
                    'prix_kg' => '7.50',
                ]],
            ], $payload),
        ];
    }

    public function test_commande_prete_a_livrer_cree_la_mission_une_seule_fois(): void
    {
        $traitement = app(TraitementEvenements::class);
        $enveloppe = $this->enveloppe([]);

        $this->assertSame('traite', $traitement->traiter($enveloppe));
        $this->assertSame('deja_traite', $traitement->traiter($enveloppe));

        // Un autre evenement pour la meme commande est acquitte sans doublon.
        $this->assertSame(
            'deja_traite',
            $traitement->traiter($this->enveloppe([], (string) Str::uuid())),
        );

        $this->assertSame(1, Livraison::query()->where('commande_id', '9001')->count());

        $livraison = Livraison::query()->where('commande_id', '9001')->firstOrFail();

        $this->assertSame('a_affecter', $livraison->statut);
        $this->assertNull($livraison->livreur_id);
        $this->assertSame('Alaoui', $livraison->client_nom);
        $this->assertSame('120.50', (string) $livraison->montant_total);
        $this->assertSame('Tomate', $livraison->lignes_json[0]['produit_nom']);

        $this->assertSame(1, LivraisonHistorique::query()
            ->where('livraison_id', $livraison->id)
            ->where('nouveau_statut', 'a_affecter')
            ->where('acteur_role', 'systeme')
            ->count());
    }

    public function test_evenement_hors_livraison_est_ignore_et_payload_invalide_rejete(): void
    {
        $traitement = app(TraitementEvenements::class);

        $enveloppeRetrait = $this->enveloppe([
            'commande_id' => '9101',
            'mode_livraison' => 'retrait',
        ]);

        $this->assertSame('ignore', $traitement->traiter($enveloppeRetrait));
        $this->assertSame(0, Livraison::query()->where('commande_id', '9101')->count());

        $enveloppeInvalide = $this->enveloppe([
            'commande_id' => '9102',
            'adresse' => '',
        ], (string) Str::uuid());

        $evenementId = $enveloppeInvalide['evenement_id'];

        try {
            $traitement->traiter($enveloppeInvalide);
            $this->fail('Un payload sans adresse doit etre refuse.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('adresse', $exception->getMessage());
        }

        // L'insertion d'idempotence est annulee avec la transaction.
        $this->assertDatabaseMissing('evenements_traites', ['evenement_id' => $evenementId]);
        $this->assertSame(0, Livraison::query()->where('commande_id', '9102')->count());
    }

    public function test_le_livreur_accepte_demarre_et_cloture_la_livraison(): void
    {
        Event::fake([LivraisonLivree::class, LivraisonEchouee::class]);

        $livraison = $this->mission();
        $livreur = $this->entetes('livreur', '50');

        $this->withHeaders($livreur)
            ->getJson('/api/livraison/livraisons/disponibles')
            ->assertOk()
            ->assertJsonPath('livraisons.0.id', (string) $livraison->id);

        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/accepter')
            ->assertOk()
            ->assertJsonPath('livraison.statut', 'acceptee')
            ->assertJsonPath('livraison.livreur_id', '50');

        $this->assertSame('acceptee', $livraison->fresh()->statut);
        $this->assertSame('50', (string) $livraison->fresh()->livreur_id);

        // La mission n'est plus disponible ni acceptable par un autre livreur.
        $this->withHeaders($this->entetes('livreur', '51'))
            ->getJson('/api/livraison/livraisons/disponibles')
            ->assertOk()
            ->assertJsonCount(0, 'livraisons');

        $this->withHeaders($this->entetes('livreur', '51'))
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/accepter')
            ->assertStatus(409)
            ->assertJsonPath('code', 'transition_invalide');

        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/demarrer')
            ->assertOk()
            ->assertJsonPath('livraison.statut', 'en_cours');

        $this->withHeaders($this->entetes('livreur', '51'))
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/livrer')
            ->assertStatus(409)
            ->assertJsonPath('code', 'livreur_non_assigne');

        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/livrer')
            ->assertOk()
            ->assertJsonPath('livraison.statut', 'livree')
            ->assertJsonPath('livraison.date_reelle', now()->toDateString());

        $this->assertSame(3, LivraisonHistorique::query()
            ->where('livraison_id', $livraison->id)
            ->count());

        Event::assertDispatched(LivraisonLivree::class, function (LivraisonLivree $evenement) use ($livraison) {
            return $evenement->livraisonId === (string) $livraison->id
                && $evenement->commandeId === '9001'
                && $evenement->livreurId === '50'
                && $evenement->dateReelle === now()->toDateString();
        });
    }

    public function test_le_livreur_signale_un_echec_avec_motif(): void
    {
        Event::fake([LivraisonLivree::class, LivraisonEchouee::class]);

        $livraison = $this->mission([
            'commande_id' => '9002',
            'livreur_id' => '50',
            'statut' => 'acceptee',
        ]);

        $livreur = $this->entetes('livreur', '50');

        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/echec', [])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->withHeaders($this->entetes('livreur', '51'))
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/echec', ['motif' => 'Client absent'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'livreur_non_assigne');

        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/echec', ['motif' => 'Client absent'])
            ->assertOk()
            ->assertJsonPath('livraison.statut', 'echec')
            ->assertJsonPath('livraison.motif_echec', 'Client absent');

        $this->assertSame('echec', $livraison->fresh()->statut);

        Event::assertDispatched(LivraisonEchouee::class, function (LivraisonEchouee $evenement) use ($livraison) {
            return $evenement->livraisonId === (string) $livraison->id
                && $evenement->commandeId === '9002'
                && $evenement->livreurId === '50'
                && $evenement->motif === 'Client absent';
        });

        // Une mission en echec ne peut plus etre relancee.
        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/demarrer')
            ->assertStatus(409)
            ->assertJsonPath('code', 'transition_invalide');
    }

    public function test_le_client_consulte_uniquement_ses_livraisons(): void
    {
        $livraison = $this->mission();

        $this->withHeaders($this->entetes('client', '300'))
            ->getJson('/api/livraison/livraisons/'.$livraison->id)
            ->assertOk()
            ->assertJsonPath('livraison.id', (string) $livraison->id)
            ->assertJsonPath('livraison.adresse', '12 rue de la Liberte')
            ->assertJsonPath('livraison.telephone_client', '0600000099')
            ->assertJsonPath('livraison.historique', []);

        $this->withHeaders($this->entetes('client', '300'))
            ->getJson('/api/livraison/livraisons/commande/9001')
            ->assertOk()
            ->assertJsonPath('livraison.commande_id', '9001');

        $this->withHeaders($this->entetes('client', '301'))
            ->getJson('/api/livraison/livraisons/'.$livraison->id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'acces_refuse');

        $this->withHeaders($this->entetes('marchand', '10'))
            ->getJson('/api/livraison/livraisons/'.$livraison->id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');
    }

    public function test_creation_interne_exige_le_jeton_service_et_refuse_un_doublon(): void
    {
        config(['souk.service_token' => 'jeton-test']);

        $payload = [
            'commande_id' => 9201,
            'client_id' => 300,
            'client_nom' => 'Alaoui',
            'client_prenom' => 'Yasmine',
            'marchand_id' => 10,
            'marche_id' => 1,
            'mode_livraison' => 'livraison',
            'adresse' => '12 rue de la Liberte',
            'ville' => 'Oujda',
            'telephone_client' => '0600000099',
            'montant_total' => '120.50',
            'lignes_json' => [[
                'produit_id' => 3,
                'produit_nom' => 'Tomate',
                'quantite_kg' => '10.000',
                'prix_kg' => '7.50',
            ]],
        ];

        $this->postJson('/interne/livraisons', $payload)
            ->assertStatus(401)
            ->assertJsonPath('code', 'jeton_service_invalide');

        $this->withHeaders(['X-Service-Token' => 'jeton-test'])
            ->postJson('/interne/livraisons', $payload)
            ->assertCreated()
            ->assertJsonPath('livraison.statut', 'a_affecter')
            ->assertJsonPath('livraison.commande_id', '9201');

        $livraison = Livraison::query()->where('commande_id', '9201')->firstOrFail();

        $this->assertSame(1, LivraisonHistorique::query()
            ->where('livraison_id', $livraison->id)
            ->where('acteur_role', 'service')
            ->count());

        $this->withHeaders(['X-Service-Token' => 'jeton-test'])
            ->postJson('/interne/livraisons', $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'commande_deja_livree');
    }
}
