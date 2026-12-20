<?php

namespace Tests\Feature;

use App\Models\Notification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\JetonsDeTest;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use DatabaseTransactions;
    use JetonsDeTest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerEnvironnement();
    }

    public function test_sans_jeton_la_liste_est_refusee(): void
    {
        $this->getJson('/api/notifications')
            ->assertStatus(401)
            ->assertJsonPath('code', 'jeton_manquant');
    }

    public function test_la_liste_ne_contient_que_mes_notifications(): void
    {
        $mienne = $this->notification('990081');
        $autre = $this->notification('990099');
        $livreur = $this->notification('990082', 'livreur');

        $reponse = $this->getJson('/api/notifications', $this->entetes('client', '990081'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (string) $mienne->id)
            ->assertJsonPath('data.0.titre', 'Commande en route')
            ->assertJsonPath('data.0.lue', false);

        $ids = collect($reponse->json('data'))->pluck('id')->all();
        $this->assertNotContains((string) $autre->id, $ids);
        $this->assertNotContains((string) $livreur->id, $ids);
        $this->assertArrayNotHasKey('destinataire_id', $reponse->json('data.0'));
    }

    public function test_la_liste_est_paginee_du_plus_recent_au_plus_ancien_et_filtrable(): void
    {
        $premiere = $this->notification('990081');
        $deuxieme = $this->notification('990081', 'client', ['lue_le' => now()]);
        $troisieme = $this->notification('990081');

        $this->getJson('/api/notifications?per_page=2', $this->entetes('client', '990081'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', (string) $troisieme->id)
            ->assertJsonPath('data.1.id', (string) $deuxieme->id)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/notifications?non_lues=1', $this->entetes('client', '990081'))
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.1.id', (string) $premiere->id);

        $this->getJson('/api/notifications?per_page=500', $this->entetes('client', '990081'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');
    }

    public function test_le_compteur_ne_compte_que_mes_non_lues(): void
    {
        $this->notification('990081');
        $this->notification('990081');
        $this->notification('990081', 'client', ['lue_le' => now()]);
        $this->notification('990099');

        $this->getJson('/api/notifications/non-lues/compte', $this->entetes('client', '990081'))
            ->assertOk()
            ->assertExactJson(['non_lues' => 2]);
    }

    public function test_je_marque_ma_notification_comme_lue(): void
    {
        $notification = $this->notification('990082', 'livreur');

        $this->postJson("/api/notifications/{$notification->id}/lue", [], $this->entetes('livreur', '990082'))
            ->assertOk()
            ->assertJsonPath('data.lue', true);

        $this->assertNotNull($notification->fresh()->lue_le);
    }

    public function test_la_notification_d_un_autre_est_introuvable(): void
    {
        $notification = $this->notification('990099');

        $this->postJson("/api/notifications/{$notification->id}/lue", [], $this->entetes('client', '990081'))
            ->assertNotFound()
            ->assertJsonPath('code', 'ressource_introuvable');

        $this->assertNull($notification->fresh()->lue_le);
    }

    public function test_tout_marquer_lu_ne_touche_que_mes_notifications(): void
    {
        $this->notification('990003', 'marchand');
        $this->notification('990003', 'marchand');
        $autre = $this->notification('990099');

        $this->postJson('/api/notifications/lues', [], $this->entetes('marchand', '990003'))
            ->assertOk()
            ->assertExactJson(['marquees' => 2]);

        $this->assertSame(0, Notification::query()->de('990003')->whereNull('lue_le')->count());
        $this->assertNull($autre->fresh()->lue_le);
    }
}
