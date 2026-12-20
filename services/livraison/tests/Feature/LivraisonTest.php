<?php

namespace Tests\Feature;

use App\Messaging\TraitementEvenements;
use App\Models\Livraison;
use App\Models\LivraisonHistorique;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Support\ScenarioLivraison;
use Tests\TestCase;

class LivraisonTest extends TestCase
{
    use DatabaseTransactions;
    use ScenarioLivraison {
        mission as missionDispatch;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparerScenario();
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
            ->whereNull('ancien_statut')
            ->where('nouveau_statut', 'a_affecter')
            ->where('acteur_role', 'systeme')
            ->count());

        // Ancien format (sans point de départ) : la fiche du marché 1 est lue,
        // le dispatch démarre ; aucun livreur à Oujda -> sans livreur.
        $this->assertSame('marché de oujda', mb_strtolower((string) $livraison->marche_nom));
        $this->assertSame('oujda', $livraison->marche_ville_normalisee);
        $this->assertSame(34.6814, $livraison->depart_latitude);
        $this->assertNull($livraison->destination_latitude);
        $this->assertNotNull($livraison->sans_livreur_le);
        $this->assertCount(1, $this->evenements('livraison.sans_livreur', $livraison));
    }

    public function test_nouveau_format_prete_a_livrer_garde_destination_frais_note_et_marche(): void
    {
        $this->livreurDisponible('8601', 400);

        $enveloppe = $this->enveloppe([
            'commande_id' => '9011',
            'marche_id' => '8801',
            'note' => 'Sonner deux fois',
            'frais_livraison' => '10.00',
            'destination_latitude' => 33.5731,
            'destination_longitude' => -7.5898,
            'marche_nom' => 'Marché test',
            'marche_ville' => 'Villetest',
            'marche_latitude' => self::DEPART[0],
            'marche_longitude' => self::DEPART[1],
        ]);

        $this->assertSame('traite', app(TraitementEvenements::class)->traiter($enveloppe));

        $livraison = Livraison::query()->where('commande_id', '9011')->firstOrFail();
        $this->assertSame(33.5731, $livraison->destination_latitude);
        $this->assertSame(-7.5898, $livraison->destination_longitude);
        $this->assertSame('10.00', (string) $livraison->frais_livraison);
        $this->assertSame('Sonner deux fois', $livraison->note_client);
        $this->assertSame('villetest', $livraison->marche_ville_normalisee);

        // La création déclenche le dispatch : première offre au livreur proche.
        $offres = $this->evenements('livraison.offre_envoyee', $livraison);
        $this->assertCount(1, $offres);
        $this->assertSame('8601', $offres[0]['livreur_id']);
        $this->assertPayloadDeBase($offres[0], $livraison);
        $this->assertArrayNotHasKey('adresse', $offres[0]);
        $this->assertArrayNotHasKey('telephone_client', $offres[0]);

        // Coordonnées hors bornes : message refusé (DLQ).
        $this->expectException(InvalidArgumentException::class);
        app(TraitementEvenements::class)->traiter($this->enveloppe([
            'commande_id' => '9012', 'destination_latitude' => 120, 'destination_longitude' => -7.5,
        ]));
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

    public function test_le_livreur_accepte_l_offre_recupere_et_cloture_la_livraison(): void
    {
        $this->livreurDisponible('50', 300);
        $livraison = $this->missionDispatch();
        $offre = app(\App\Services\DispatchLivraison::class)->envoyerOffreSuivante((string) $livraison->id);
        $livreur = $this->entetes('livreur', '50');

        // L'ancienne route d'acceptation directe n'existe plus.
        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/accepter')
            ->assertNotFound();

        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livreur/offres/'.$offre->id.'/accepter')
            ->assertOk()
            ->assertJsonPath('course.statut', 'acceptee')
            ->assertJsonPath('course.etape', 'vers_marche')
            ->assertJsonPath('course.livreur_id', '50')
            ->assertJsonPath('course.telephone_client', '0600000099');

        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/demarrer')
            ->assertOk()
            ->assertJsonPath('livraison.statut', 'en_cours')
            ->assertJsonPath('livraison.etape', 'vers_client');

        $this->assertNotNull($livraison->fresh()->recuperee_le);

        $this->declarerLivreur('51');
        $this->withHeaders($this->entetes('livreur', '51'))
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/livrer')
            ->assertStatus(409)
            ->assertJsonPath('code', 'livreur_non_assigne');

        $this->withHeaders($livreur)
            ->postJson('/api/livraison/livraisons/'.$livraison->id.'/livrer')
            ->assertOk()
            ->assertJsonPath('livraison.statut', 'livree')
            ->assertJsonPath('livraison.date_reelle', now()->toDateString());

        foreach (['livraison.acceptee', 'livraison.demarree', 'livraison.livree'] as $type) {
            $evenements = $this->evenements($type, $livraison);
            $this->assertCount(1, $evenements, $type);
            $this->assertPayloadDeBase($evenements[0], $livraison);
            $this->assertSame('50', $evenements[0]['livreur_id']);
        }

        $this->assertSame(now()->toDateString(), $this->evenements('livraison.livree', $livraison)[0]['date_reelle']);
    }

    public function test_le_livreur_signale_un_echec_avec_motif(): void
    {
        $this->declarerLivreur('50');
        $this->declarerLivreur('51');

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

        $echecs = $this->evenements('livraison.echouee', $livraison);
        $this->assertCount(1, $echecs);
        $this->assertSame('9002', $echecs[0]['commande_id']);
        $this->assertSame('50', $echecs[0]['livreur_id']);
        $this->assertSame('Client absent', $echecs[0]['motif']);
        $this->assertTrue($echecs[0]['decision_stock_requise']);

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

        // Le marchand de la commande suit sa livraison ; un autre marchand non.
        $this->withHeaders($this->entetes('marchand', '10'))
            ->getJson('/api/livraison/livraisons/'.$livraison->id)
            ->assertOk()
            ->assertJsonPath('livraison.adresse', '12 rue de la Liberte');

        $this->withHeaders($this->entetes('marchand', '11'))
            ->getJson('/api/livraison/livraisons/'.$livraison->id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'acces_refuse');

        $this->withHeaders($this->entetes('fournisseur', '12'))
            ->getJson('/api/livraison/livraisons/'.$livraison->id)
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');
    }

    public function test_creation_interne_exige_le_jeton_service_et_refuse_un_doublon(): void
    {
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
