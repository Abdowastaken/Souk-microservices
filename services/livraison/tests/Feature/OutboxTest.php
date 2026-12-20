<?php

namespace Tests\Feature;

use App\Events\EvenementLivraison;
use App\Messaging\PublicationRabbitMq;
use App\Messaging\RelaisOutbox;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Outbox transactionnelle : l'événement est écrit avec le changement d'état,
 * publié plus tard par le relais (même si RabbitMQ était arrêté), sans doublon.
 * RabbitMQ est remplacé par une publication simulée qui enregistre les appels.
 */
class OutboxTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> evenement_id publiés avec succès. */
    private array $publies = [];

    /** evenement_id dont la publication échoue (broker arrêté). */
    private array $enPanne = [];

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;

        $this->app->instance(PublicationRabbitMq::class, new class($test) extends PublicationRabbitMq
        {
            public function __construct(private readonly OutboxTest $test) {}

            public function publier(string $type, array $enveloppe): void
            {
                $this->test->publication($enveloppe);
            }
        });
    }

    public function publication(array $enveloppe): void
    {
        if (in_array($enveloppe['evenement_id'], $this->enPanne, true)) {
            throw new RuntimeException('Connexion à RabbitMQ refusée.');
        }

        $this->publies[] = $enveloppe['evenement_id'];
    }

    private function evenement(): EvenementLivraison
    {
        return new EvenementLivraison('livraison.acceptee', ['livraison_id' => '424242', 'commande_id' => '424242', 'client_id' => '300', 'marchand_id' => '10', 'livreur_id' => '82', 'etape' => 'vers_marche']);
    }

    private function ligne(string $evenementId): ?object
    {
        return DB::table('outbox_evenements')->where('evenement_id', $evenementId)->first();
    }

    public function test_l_evenement_n_existe_que_si_la_transaction_est_validee(): void
    {
        $annule = $this->evenement();

        try {
            DB::transaction(function () use ($annule) {
                \App\Messaging\Outbox::enregistrer($annule);

                throw new RuntimeException('Échec après l’écriture.');
            });
        } catch (RuntimeException) {
        }

        $this->assertNull($this->ligne($annule->evenementId()));

        $valide = $this->evenement();
        DB::transaction(fn () => \App\Messaging\Outbox::enregistrer($valide));

        $ligne = $this->ligne($valide->evenementId());
        $this->assertNotNull($ligne);
        $this->assertNull($ligne->publie_le);
        $this->assertSame($valide->type(), $ligne->type);
        // MySQL normalise l'ordre des clés JSON : comparaison sans ordre.
        $this->assertEquals($valide->payload(), json_decode($ligne->enveloppe, true)['payload']);
        $this->assertSame([], $this->publies, 'Rien n’est publié tant que le relais n’est pas passé.');
    }

    public function test_publie_plus_tard_quand_rabbitmq_etait_arrete_puis_sans_doublon(): void
    {
        $evenement = $this->evenement();
        \App\Messaging\Outbox::enregistrer($evenement);
        $id = $evenement->evenementId();

        $this->enPanne = [$id];
        app(RelaisOutbox::class)->relayer();

        $ligne = $this->ligne($id);
        $this->assertNull($ligne->publie_le);
        $this->assertSame(1, (int) $ligne->tentatives);
        $this->assertStringContainsString('RabbitMQ', (string) $ligne->derniere_erreur);
        $this->assertNotNull($ligne->prochain_essai_le);

        // Le broker revient, mais le délai de reprise n'est pas écoulé.
        $this->enPanne = [];
        app(RelaisOutbox::class)->relayer();
        $this->assertNotContains($id, $this->publies);

        $this->travel(5)->seconds();
        app(RelaisOutbox::class)->relayer();

        $this->assertSame(1, count(array_keys($this->publies, $id, true)));
        $ligne = $this->ligne($id);
        $this->assertNotNull($ligne->publie_le);
        $this->assertNull($ligne->derniere_erreur);

        // Passages suivants : déjà publié, jamais republié.
        app(RelaisOutbox::class)->relayer();
        app(RelaisOutbox::class)->relayer();
        $this->assertSame(1, count(array_keys($this->publies, $id, true)));
    }

    public function test_la_jauge_prometheus_compte_les_evenements_en_attente(): void
    {
        \App\Messaging\Outbox::enregistrer($this->evenement());

        $this->get('/metrics')
            ->assertOk()
            ->assertSee('souk_outbox_evenements_en_attente{service="livraison"}', false)
            ->assertSee('souk_outbox_plus_ancien_secondes', false);

        $attendu = DB::table('outbox_evenements')->whereNull('publie_le')->count();
        $this->assertGreaterThanOrEqual(1, $attendu);
        $this->assertMatchesRegularExpression(
            '/souk_outbox_evenements_en_attente\{service="livraison"\} '.$attendu.'\n/',
            $this->get('/metrics')->getContent(),
        );
    }
}
