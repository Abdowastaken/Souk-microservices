<?php

namespace Tests\Feature;

use Tests\Support\JetonsDeTest;
use Tests\TestCase;

class AutorisationCanalTest extends TestCase
{
    use JetonsDeTest;

    private const URL = '/api/notifications/broadcasting/auth';

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerEnvironnement();
    }

    public function test_j_obtiens_la_signature_de_mon_propre_canal(): void
    {
        $reponse = $this->post(self::URL, [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-client.990081',
        ], $this->entetes('client', '990081'))->assertOk();

        $attendu = config('broadcasting.connections.reverb.key').':'.hash_hmac(
            'sha256',
            '1234.5678:private-client.990081',
            (string) config('broadcasting.connections.reverb.secret'),
        );

        $this->assertSame($attendu, $reponse->json('auth'));
    }

    public function test_chaque_role_a_son_prefixe_de_canal(): void
    {
        $this->post(self::URL, ['socket_id' => '1.2', 'channel_name' => 'private-livreur.990082'], $this->entetes('livreur', '990082'))
            ->assertOk();
        $this->post(self::URL, ['socket_id' => '1.2', 'channel_name' => 'private-marchand.990003'], $this->entetes('marchand', '990003'))
            ->assertOk();
    }

    public function test_je_ne_peux_pas_m_abonner_au_canal_d_un_autre_utilisateur(): void
    {
        $this->post(self::URL, [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-client.990099',
        ], $this->entetes('client', '990081'))
            ->assertForbidden()
            ->assertJsonPath('code', 'canal_interdit');
    }

    public function test_le_prefixe_doit_correspondre_a_mon_role(): void
    {
        // Même identifiant, mais un client ne lit jamais un canal de livreur.
        $this->post(self::URL, [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-livreur.990081',
        ], $this->entetes('client', '990081'))
            ->assertForbidden()
            ->assertJsonPath('code', 'canal_interdit');

        $this->post(self::URL, [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-marchand.990082',
        ], $this->entetes('livreur', '990082'))->assertForbidden();
    }

    public function test_un_canal_public_ou_mal_forme_est_refuse(): void
    {
        foreach (['client.990081', 'private-client.990081.x', 'presence-client.990081', 'private-client.0990081'] as $canal) {
            $this->post(self::URL, ['socket_id' => '1.2', 'channel_name' => $canal], $this->entetes('client', '990081'))
                ->assertForbidden();
        }
    }

    public function test_les_roles_sans_canal_sont_refuses(): void
    {
        foreach (['admin', 'responsable', 'fournisseur'] as $role) {
            $this->post(self::URL, ['socket_id' => '1.2', 'channel_name' => 'private-client.990001'], $this->entetes($role, '990001'))
                ->assertForbidden()
                ->assertJsonPath('code', 'role_insuffisant');
        }
    }

    public function test_sans_jeton_ou_sans_socket_id(): void
    {
        $this->postJson(self::URL, ['socket_id' => '1.2', 'channel_name' => 'private-client.990081'])
            ->assertStatus(401);

        $this->postJson(self::URL, ['channel_name' => 'private-client.990081'], $this->entetes('client', '990081'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->postJson(self::URL, ['socket_id' => 'abc', 'channel_name' => 'private-client.990081'], $this->entetes('client', '990081'))
            ->assertStatus(422);
    }
}
