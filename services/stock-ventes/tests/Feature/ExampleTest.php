<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_la_racine_repond_en_json(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertJsonPath('service', 'stock-ventes');
    }
}
