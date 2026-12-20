<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_le_service_repond_sur_health(): void
    {
        $this->get('/health')
            ->assertOk()
            ->assertJson([
                'service' => 'notifications',
                'base_de_donnees' => 'notifications_db',
                'statut' => 'ok',
            ]);
    }

    public function test_le_service_repond_via_le_prefixe_api_de_la_gateway(): void
    {
        $this->get('/api/notifications/health')
            ->assertOk()
            ->assertJsonPath('statut', 'ok')
            ->assertJsonPath('prefixe_api', '/api/notifications');
    }
}
