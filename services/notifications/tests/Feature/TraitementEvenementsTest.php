<?php

namespace Tests\Feature;

use App\Events\NotificationDiffusee;
use App\Messaging\TraitementEvenements;
use App\Models\Notification;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Tests\Support\JetonsDeTest;
use Tests\TestCase;

class TraitementEvenementsTest extends TestCase
{
    use DatabaseTransactions;
    use JetonsDeTest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerEnvironnement();

        // La diffusion réelle n'est exercée que par le test de panne (et par
        // WebSocketTest contre le vrai serveur Reverb).
        if ($this->name() !== 'test_une_panne_de_reverb_ne_perd_pas_la_notification') {
            Event::fake([NotificationDiffusee::class]);
        }
    }

    private function traiter(array $enveloppe): string
    {
        return app(TraitementEvenements::class)->traiter($enveloppe);
    }

    public function test_une_offre_est_notifiee_au_livreur_sans_aucune_donnee_du_client(): void
    {
        $this->assertSame('traite', $this->traiter($this->enveloppe('livraison.offre_envoyee', $this->payloadLivraison([
            'etape' => 'recherche',
            'offre_id' => '990900',
            'rang' => 1,
            'expire_le' => '2026-12-20T10:00:30+01:00',
            'delai_s' => 30,
            'marche_nom' => 'Marché central de Casablanca',
            'distance_livreur_marche_m' => 445,
            'distance_marche_client_m' => 2350,
            'frais_livraison' => '10.00',
        ]))));

        /** @var Notification $notification */
        $notification = Notification::query()->de('990082')->sole();

        $this->assertSame('livreur', $notification->destinataire_role);
        $this->assertSame('offre.recue', $notification->type);
        $this->assertSame(
            'Retrait à Marché central de Casablanca (445 m de vous), livraison à 2,4 km du marché, frais 10,00 DH. Répondez dans les 30 secondes.',
            $notification->corps,
        );
        $this->assertSame('990900', $notification->donnees['offre_id']);
        $this->assertSame('2026-12-20T10:00:30+01:00', $notification->donnees['expire_le']);
        $this->assertSame(30, $notification->donnees['delai_s']);
        $this->assertArrayNotHasKey('client_id', $notification->donnees);
        $this->assertSame(0, Notification::query()->de('990081')->count());

        Event::assertDispatched(NotificationDiffusee::class, function (NotificationDiffusee $evenement) {
            return $evenement->broadcastOn()[0]->name === 'private-livreur.990082'
                && $evenement->broadcastAs() === 'notification'
                && $evenement->broadcastWith()['type'] === 'offre.recue';
        });
    }

    public function test_l_alerte_des_100_m_est_envoyee_au_client_sans_la_position_ni_la_distance(): void
    {
        $this->traiter($this->enveloppe('livraison.proche', $this->payloadLivraison([
            'etape' => 'arrive',
            'distance_m' => 62,
            'rayon_m' => 100,
        ])));

        /** @var Notification $notification */
        $notification = Notification::query()->de('990081')->sole();

        $this->assertSame('client', $notification->destinataire_role);
        $this->assertSame('livraison.proche', $notification->type);
        $this->assertSame('Votre livreur est à moins de 100 m, préparez-vous à récupérer votre commande.', $notification->corps);
        // assertEquals : MySQL réordonne les clés d'une colonne JSON.
        $this->assertEquals(['commande_id' => '990700', 'livraison_id' => '990500', 'etape' => 'arrive'], $notification->donnees);
        $this->assertStringNotContainsString('62', json_encode($notification->toArray()));

        Event::assertDispatched(NotificationDiffusee::class, fn ($e) => $e->broadcastOn()[0]->name === 'private-client.990081');
    }

    public function test_l_acceptation_previent_le_client_et_le_marchand(): void
    {
        $this->traiter($this->enveloppe('livraison.acceptee', $this->payloadLivraison([
            'offre_id' => '990900',
            'livreur_prenom' => 'Karim',
        ])));

        $client = Notification::query()->de('990081')->sole();
        $marchand = Notification::query()->de('990003')->sole();

        $this->assertSame('livraison.livreur_trouve', $client->type);
        $this->assertStringNotContainsString('Karim', $client->corps.json_encode($client->donnees));
        $this->assertSame('marchand', $marchand->destinataire_role);
        $this->assertSame('Karim a accepté la livraison de la commande n° 990700.', $marchand->corps);
        Event::assertDispatchedTimes(NotificationDiffusee::class, 2);
    }

    public function test_chaque_etape_donne_un_texte_au_bon_destinataire(): void
    {
        $cas = [
            ['commande.prete_a_livrer', ['commande_id' => '990700', 'client_id' => '990081', 'marchand_id' => '990003', 'mode_livraison' => 'livraison', 'client_nom' => 'Idrissi', 'telephone_client' => '0600000007', 'adresse' => '1 rue X'], '990081', 'commande.prete'],
            ['livraison.demarree', $this->payloadLivraison(['etape' => 'vers_client']), '990081', 'livraison.en_route'],
            ['livraison.livree', $this->payloadLivraison(['etape' => 'livree']), '990081', 'livraison.livree'],
            ['livraison.echouee', $this->payloadLivraison(['etape' => 'echec', 'motif' => 'client_injoignable']), '990081', 'livraison.echouee'],
            ['livraison.sans_livreur', $this->payloadLivraison(['etape' => 'sans_livreur', 'livreur_id' => null, 'raison' => 'aucun_candidat']), '990003', 'livraison.sans_livreur'],
            ['livraison.offre_expiree', $this->payloadLivraison(['offre_id' => '990901']), '990082', 'offre.expiree'],
            ['livraison.offre_annulee', $this->payloadLivraison(['offre_id' => null, 'course_annulee' => true]), '990082', 'course.annulee'],
            ['commande.client.echouee', ['commande_id' => '990700', 'client_id' => '990081', 'marchand_id' => '990003', 'motif' => 'client_injoignable', 'decision_stock' => 'en_attente'], '990003', 'commande.decision_stock_requise'],
        ];

        foreach ($cas as [$type, $payload, $destinataire, $typeNotification]) {
            $this->assertSame('traite', $this->traiter($this->enveloppe($type, $payload)), $type);

            $derniere = Notification::query()->orderByDesc('id')->first();
            $this->assertSame($destinataire, (string) $derniere->destinataire_id, $type);
            $this->assertSame($typeNotification, $derniere->type, $type);
            $this->assertNotSame('', $derniere->titre);
        }

        $decision = Notification::query()->where('type', 'commande.decision_stock_requise')->de('990003')->sole();
        $this->assertSame('Livraison échouée : décision de stock requise', $decision->titre);
        $this->assertStringContainsString('(client injoignable)', $decision->corps);

        // Aucune donnée personnelle de commande.prete_a_livrer n'est recopiée.
        $prete = Notification::query()->where('type', 'commande.prete')->de('990081')->sole();
        $this->assertStringNotContainsString('0600000007', json_encode($prete->toArray()));
        $this->assertStringNotContainsString('Idrissi', json_encode($prete->toArray()));
    }

    public function test_un_evenement_rejoue_ne_cree_aucun_doublon(): void
    {
        $enveloppe = $this->enveloppe('livraison.acceptee', $this->payloadLivraison(['livreur_prenom' => 'Karim']));

        $this->assertSame('traite', $this->traiter($enveloppe));
        $this->assertSame('deja_traite', $this->traiter($enveloppe));
        $this->assertSame('deja_traite', $this->traiter($enveloppe));

        $this->assertSame(2, Notification::query()->where('evenement_id', $enveloppe['evenement_id'])->count());
        Event::assertDispatchedTimes(NotificationDiffusee::class, 2);
    }

    public function test_un_retrait_pret_est_acquitte_sans_notification(): void
    {
        $enveloppe = $this->enveloppe('commande.prete_a_livrer', ['commande_id' => '990700', 'client_id' => '990081', 'mode_livraison' => 'retrait']);

        $this->assertSame('ignore', $this->traiter($enveloppe));
        $this->assertSame(0, Notification::query()->de('990081')->count());
        $this->assertTrue(DB::table('evenements_traites')->where('evenement_id', $enveloppe['evenement_id'])->exists());
    }

    public function test_un_payload_invalide_part_en_dlq_sans_etre_marque_traite(): void
    {
        $enveloppe = $this->enveloppe('livraison.proche', $this->payloadLivraison(['client_id' => null]));

        try {
            $this->traiter($enveloppe);
            $this->fail('Une exception était attendue.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('client_id', $exception->getMessage());
        }

        $this->assertFalse(DB::table('evenements_traites')->where('evenement_id', $enveloppe['evenement_id'])->exists());

        $this->expectException(InvalidArgumentException::class);
        $this->traiter($this->enveloppe('livraison.position', $this->payloadLivraison()));
    }

    public function test_une_panne_de_reverb_ne_perd_pas_la_notification(): void
    {
        // Diffusion réelle vers un port fermé : aucune exception ne remonte.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
        ]);
        app(BroadcastManager::class)->purge('reverb');

        $this->assertSame('traite', $this->traiter($this->enveloppe('livraison.livree', $this->payloadLivraison(['etape' => 'livree']))));
        $this->assertSame(1, Notification::query()->de('990081')->where('type', 'livraison.livree')->count());
    }
}
