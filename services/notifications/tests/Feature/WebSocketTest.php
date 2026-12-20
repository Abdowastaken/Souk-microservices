<?php

namespace Tests\Feature;

use App\Messaging\TraitementEvenements;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ClientWebSocket;
use Tests\Support\JetonsDeTest;
use Tests\TestCase;

/**
 * Bout en bout contre le VRAI serveur Reverb (conteneur notifications-reverb) :
 * connexion WebSocket, signature par /broadcasting/auth, abonnement au canal
 * privé, réception d'une notification issue d'un événement RabbitMQ.
 *
 * Ignoré (skipped) seulement si le serveur est injoignable, par exemple dans
 * un « docker compose run --no-deps » sans notifications-reverb.
 */
class WebSocketTest extends TestCase
{
    use DatabaseTransactions;
    use JetonsDeTest;

    /** @var list<ClientWebSocket> */
    private array $clients = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerEnvironnement();
        config(['broadcasting.default' => 'reverb']);
    }

    protected function tearDown(): void
    {
        foreach ($this->clients as $client) {
            $client->fermer();
        }

        parent::tearDown();
    }

    private function connecter(string $origine = 'http://localhost:8080'): ClientWebSocket
    {
        $options = config('broadcasting.connections.reverb.options');
        $chemin = '/app/'.config('broadcasting.connections.reverb.key')
            .'?protocol=7&client=js&version=8.4.0&flash=false';

        $client = ClientWebSocket::ouvrir((string) $options['host'], (int) $options['port'], $chemin, $origine);

        if ($client === null) {
            $this->markTestSkipped('Serveur Reverb injoignable ('.$options['host'].':'.$options['port'].').');
        }

        return $this->clients[] = $client;
    }

    private function socketId(ClientWebSocket $client): string
    {
        $etabli = $client->attendre('pusher:connection_established');
        $this->assertNotNull($etabli, 'Connexion WebSocket non établie.');

        return (string) $this->donnees($etabli)['socket_id'];
    }

    /**
     * Protocole Pusher : data est une chaîne JSON (ou déjà un objet).
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function donnees(array $message): array
    {
        $data = $message['data'] ?? [];

        return is_string($data) ? (array) json_decode($data, true) : (array) $data;
    }

    public function test_un_client_autorise_recoit_sa_notification_en_temps_reel(): void
    {
        $client = $this->connecter();
        $socketId = $this->socketId($client);

        $auth = $this->post('/api/notifications/broadcasting/auth', [
            'socket_id' => $socketId,
            'channel_name' => 'private-client.990081',
        ], $this->entetes('client', '990081'))->assertOk()->json('auth');

        $client->envoyer(['event' => 'pusher:subscribe', 'data' => ['channel' => 'private-client.990081', 'auth' => $auth]]);
        $this->assertNotNull($client->attendre('pusher_internal:subscription_succeeded'), 'Abonnement refusé.');

        app(TraitementEvenements::class)->traiter($this->enveloppe('livraison.proche', $this->payloadLivraison([
            'etape' => 'arrive',
            'distance_m' => 40,
            'rayon_m' => 100,
        ])));

        $recu = $client->attendre('notification');

        $this->assertNotNull($recu, 'Aucune notification reçue sur le WebSocket.');
        $this->assertSame('private-client.990081', $recu['channel']);

        $donnees = $this->donnees($recu);
        $this->assertSame('livraison.proche', $donnees['type']);
        $this->assertSame('Votre livreur est à moins de 100 m, préparez-vous à récupérer votre commande.', $donnees['corps']);
        $this->assertArrayNotHasKey('distance_m', $donnees['donnees']);
    }

    public function test_une_signature_ne_permet_pas_d_ecouter_le_canal_d_un_autre(): void
    {
        $client = $this->connecter();
        $socketId = $this->socketId($client);

        $auth = $this->post('/api/notifications/broadcasting/auth', [
            'socket_id' => $socketId,
            'channel_name' => 'private-client.990081',
        ], $this->entetes('client', '990081'))->assertOk()->json('auth');

        // Signature valide, mais pour un autre canal : Reverb refuse.
        $client->envoyer(['event' => 'pusher:subscribe', 'data' => ['channel' => 'private-client.990099', 'auth' => $auth]]);

        $erreur = $client->attendre('pusher:error');
        $this->assertNotNull($erreur, 'Reverb aurait dû refuser l’abonnement.');
        $this->assertSame(4009, $this->donnees($erreur)['code']);
    }

    public function test_une_origine_non_autorisee_est_refusee(): void
    {
        $client = $this->connecter('http://site-pirate.example');

        $erreur = $client->attendre('pusher:error');
        $this->assertNotNull($erreur, 'Reverb aurait dû refuser cette origine.');
        $this->assertSame(4009, $this->donnees($erreur)['code']);
    }
}
