<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Les stocks sont normalement alimentés par commande.receptionnee : le jeu de
     * démonstration (stocks et ventes sur 6 mois) n'est semé qu'en local / démo.
     */
    public function run(): void
    {
        if (app()->environment(['local', 'demo'])) {
            $this->call(DemoStatistiquesSeeder::class);
        }
    }
}
