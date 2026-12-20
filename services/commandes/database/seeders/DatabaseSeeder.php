<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Les commandes n'ont pas de référentiel propre : le jeu de démonstration
     * (historique de 6 mois pour les statistiques) n'est semé qu'en local / démo.
     */
    public function run(): void
    {
        if (app()->environment(['local', 'demo'])) {
            $this->call(DemoStatistiquesSeeder::class);
        }
    }
}
