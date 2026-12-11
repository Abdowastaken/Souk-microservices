<?php

namespace Database\Seeders;

use App\Models\Fournisseur;
use App\Models\Utilisateur;
use Illuminate\Database\Seeder;

/**
 * Jeu de démonstration de la phase 2 (auth-users).
 *
 * Mot de passe commun : MotDePasse123!
 * Le seeder est idempotent : il peut être relancé sans doublon.
 */
class DatabaseSeeder extends Seeder
{
    private const MOT_DE_PASSE = 'MotDePasse123!';

    public function run(): void
    {
        $admin = $this->compte('0600000001', 'admin@souk.ma', 'Alaoui', 'Youssef', 'admin', null, 'AB100001');

        $this->compte('0600000002', 'responsable@souk.ma', 'Bennani', 'Salma', 'responsable', 1, 'AB100002');

        $this->compte('0600000003', 'marchand1@souk.ma', 'El Amrani', 'Hamza', 'marchand', 1, 'AB100003');
        $this->compte('0600000004', 'marchand2@souk.ma', 'Chraibi', 'Nadia', 'marchand', 1, 'AB100004');

        $fournisseur1 = $this->compte('0600000005', 'ferme.beldi@souk.ma', 'Beldi', 'Rachid', 'fournisseur', null, 'AB100005');
        $fournisseur2 = $this->compte('0600000006', 'coop.agadir@souk.ma', 'Amghar', 'Fatima', 'fournisseur', null, 'AB100006');

        $this->profilFournisseur($fournisseur1, $admin, [
            'type' => 'ferme',
            'ville' => 'Berkane',
            'adresse' => 'Route de Saïdia, km 4',
            'superficie_ha' => 12.50,
            'cultures_principales' => 'tomate, pomme de terre, carotte',
        ]);

        $this->profilFournisseur($fournisseur2, $admin, [
            'type' => 'cooperative',
            'ville' => 'Agadir',
            'adresse' => 'Zone agricole Aït Melloul',
            'superficie_ha' => 40.00,
            'cultures_principales' => 'orange, banane, pomme',
        ]);
    }

    private function compte(
        string $telephone,
        string $email,
        string $nom,
        string $prenom,
        string $role,
        ?int $marcheId,
        string $cin,
    ): Utilisateur {
        return Utilisateur::updateOrCreate(
            ['telephone' => $telephone],
            [
                'nom' => $nom,
                'prenom' => $prenom,
                'cin' => $cin,
                'email' => $email,
                'ville' => 'Casablanca',
                'mot_de_passe' => self::MOT_DE_PASSE,
                'role' => $role,
                'marche_id' => $marcheId,
                'statut' => 'actif',
            ],
        );
    }

    private function profilFournisseur(Utilisateur $utilisateur, Utilisateur $admin, array $profil): void
    {
        Fournisseur::updateOrCreate(
            ['utilisateur_id' => $utilisateur->id],
            $profil + [
                'statut_validation' => 'valide',
                'valide_par' => $admin->id,
                'date_validation' => now(),
            ],
        );
    }
}
