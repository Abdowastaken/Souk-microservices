<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Fournisseur;
use App\Models\Livreur;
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

    /** Marché des comptes de démonstration (responsable, marchands, livreurs). */
    private const MARCHE_DEMO = 1;

    public function run(): void
    {
        $admin = $this->compte('0600000001', 'admin@souk.ma', 'Alaoui', 'Youssef', 'admin', null, 'AB100001');

        $this->compte('0600000002', 'responsable@souk.ma', 'Bennani', 'Salma', 'responsable', self::MARCHE_DEMO, 'AB100002');

        $this->compte('0600000003', 'marchand1@souk.ma', 'El Amrani', 'Hamza', 'marchand', self::MARCHE_DEMO, 'AB100003');
        $this->compte('0600000004', 'marchand2@souk.ma', 'Chraibi', 'Nadia', 'marchand', self::MARCHE_DEMO, 'AB100004');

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

        // Client final : informations personnelles complètes et profil d'analyse.
        $client = $this->compte('0600000007', 'client@souk.ma', 'Idrissi', 'Amina', 'client', null, 'AB100007', [
            'date_naissance' => '1994-05-12',
            'sexe' => 'femme',
            'adresse' => '12 rue Ibn Battouta',
        ]);

        Client::updateOrCreate(
            ['utilisateur_id' => $client->id],
            [
                'quartier' => 'Maârif',
                'profession' => 'Enseignante',
                'taille_foyer' => 4,
                'mode_reception_prefere' => 'livraison',
                'canal_decouverte' => 'reseaux_sociaux',
                'consentement_donnees' => true,
                'date_consentement' => now(),
            ],
        );

        // Livreurs du marché de démonstration : un validé, un en attente.
        $livreurValide = $this->compte('0600000008', 'livreur1@souk.ma', 'Tazi', 'Karim', 'livreur', self::MARCHE_DEMO, 'AB100008');
        $livreurEnAttente = $this->compte('0600000009', 'livreur2@souk.ma', 'Ouali', 'Mehdi', 'livreur', self::MARCHE_DEMO, 'AB100009');

        Livreur::updateOrCreate(
            ['utilisateur_id' => $livreurValide->id],
            [
                'type_vehicule' => 'moto',
                'zone_livraison' => 'Maârif, Gauthier, Racine',
                'statut_validation' => 'valide',
                'valide_par' => $admin->id,
                'date_validation' => now(),
                'motif_refus' => null,
            ],
        );

        Livreur::updateOrCreate(
            ['utilisateur_id' => $livreurEnAttente->id],
            [
                'type_vehicule' => 'velo',
                'zone_livraison' => 'Bourgogne',
                'statut_validation' => 'en_attente',
                'valide_par' => null,
                'date_validation' => null,
                'motif_refus' => null,
            ],
        );

        // Historique de démonstration pour les statistiques : jamais hors local / démo.
        if (app()->environment(['local', 'demo'])) {
            $this->call(DemoStatistiquesSeeder::class);
        }

        // Marché 2 (Rabat) : identifiants explicites et stables pour rester alignés
        // avec marche_db et stock_ventes_db, même après un historique local.
        $this->compteStable(
            51, '0600000012', 'responsable2@souk.ma', 'Kabbaj', 'Yasmine',
            'responsable', 2, 'AB100012', ['ville' => 'Rabat'],
        );
        $this->compteStable(
            52, '0600000013', 'marchand3@souk.ma', 'Tahiri', 'Othmane',
            'marchand', 2, 'AB100013', ['ville' => 'Rabat'],
        );
        $this->compteStable(
            53, '0600000014', 'marchand4@souk.ma', 'Cherkaoui', 'Imane',
            'marchand', 2, 'AB100014', ['ville' => 'Rabat'],
        );
        $livreur3 = $this->compteStable(
            54, '0600000015', 'livreur3@souk.ma', 'Fassi', 'Reda',
            'livreur', 2, 'AB100015', ['ville' => 'Rabat'],
        );

        Livreur::updateOrCreate(
            ['utilisateur_id' => $livreur3->id],
            [
                'type_vehicule' => 'moto',
                'zone_livraison' => 'Agdal, Hassan, Océan',
                'statut_validation' => 'valide',
                'valide_par' => $admin->id,
                'date_validation' => now(),
                'motif_refus' => null,
            ],
        );
    }

    /**
     * Compte créé avec un identifiant explicite s'il n'existe pas encore (jamais
     * de décalage d'auto-increment entre une base neuve et une base locale).
     *
     * @param  array<string, mixed>  $complements
     */
    private function compteStable(
        int $id,
        string $telephone,
        string $email,
        string $nom,
        string $prenom,
        string $role,
        ?int $marcheId,
        string $cin,
        array $complements = [],
    ): Utilisateur {
        $existant = Utilisateur::where('telephone', $telephone)->first();

        if ($existant) {
            return $existant;
        }

        $utilisateur = new Utilisateur($complements + [
            'nom' => $nom,
            'prenom' => $prenom,
            'cin' => $cin,
            'email' => $email,
            'ville' => 'Casablanca',
            'mot_de_passe' => self::MOT_DE_PASSE,
            'role' => $role,
            'marche_id' => $marcheId,
            'statut' => 'actif',
            'telephone' => $telephone,
        ]);
        $utilisateur->id = $id;
        $utilisateur->save();

        return $utilisateur;
    }

    /**
     * @param  array<string, mixed>  $complements  champs personnels supplémentaires (date_naissance, sexe, adresse…)
     */
    private function compte(
        string $telephone,
        string $email,
        string $nom,
        string $prenom,
        string $role,
        ?int $marcheId,
        string $cin,
        array $complements = [],
    ): Utilisateur {
        return Utilisateur::updateOrCreate(
            ['telephone' => $telephone],
            $complements + [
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
