<?php

namespace Database\Seeders;

use App\Models\Utilisateur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Historique de démonstration (environnement local / démo uniquement) :
 * inscriptions de clients réparties sur les 6 derniers mois (âges, villes et
 * canaux variés, un client sans consentement) et un fournisseur en attente
 * de validation. Les comptes de DatabaseSeeder (0600000001 à 0600000009)
 * ne sont pas touchés.
 *
 * Idempotent : un compte est identifié par son téléphone ; un compte existant
 * n'est jamais modifié. Mot de passe commun : MotDePasse123!
 */
class DemoStatistiquesSeeder extends Seeder
{
    private const MOT_DE_PASSE = 'MotDePasse123!';

    /**
     * [décalage, téléphone, nom, prénom, sexe, naissance, ville, quartier,
     *  profession, taille foyer, mode de réception, canal, consentement]
     */
    private const CLIENTS = [
        [5, '0700000101', 'Berrada', 'Khadija', 'femme', '1988-04-12', 'Casablanca', 'Maârif', 'Comptable', 4, 'livraison', 'bouche_a_oreille', true],
        [5, '0700000102', 'Lahlou', 'Omar', 'homme', '2001-09-03', 'Casablanca', 'Gauthier', 'Étudiant', 2, 'retrait', 'reseaux_sociaux', true],
        [4, '0700000103', 'Fassi', 'Imane', 'femme', '1975-01-27', 'Rabat', 'Agdal', 'Médecin', 5, 'livraison', 'publicite', true],
        [4, '0700000104', 'Skalli', 'Youness', 'homme', '1994-11-15', 'Casablanca', 'Bourgogne', 'Développeur', 1, 'livraison', 'reseaux_sociaux', true],
        [3, '0700000105', 'Naciri', 'Hajar', 'femme', '1962-06-30', 'Marrakech', 'Guéliz', 'Retraitée', 2, 'retrait', 'bouche_a_oreille', true],
        [3, '0700000106', 'Kettani', 'Mehdi', 'homme', '1999-02-08', 'Casablanca', 'Maârif', null, 3, 'retrait', 'autre', true],
        [2, '0700000107', 'Benjelloun', 'Sara', 'femme', '1983-08-19', 'Rabat', 'Hassan', 'Enseignante', 4, 'livraison', 'publicite', true],
        [2, '0700000108', 'Alami', 'Anas', 'homme', '2009-12-01', 'Casablanca', 'Racine', 'Lycéen', 5, 'retrait', 'reseaux_sociaux', true],
        [1, '0700000109', 'Tahiri', 'Nawal', 'femme', '1991-03-22', 'Casablanca', 'Gauthier', 'Pharmacienne', 3, 'livraison', 'reseaux_sociaux', true],
        [1, '0700000110', 'Chami', 'Rachid', 'homme', '1957-07-07', 'Marrakech', 'Hivernage', 'Commerçant', 6, 'livraison', 'bouche_a_oreille', true],
        [0, '0700000111', 'Ziani', 'Salma', 'femme', '1996-10-10', 'Casablanca', 'Bourgogne', 'Architecte', 2, 'livraison', 'publicite', true],
        [0, '0700000112', 'Mansouri', 'Hicham', 'homme', '1979-05-05', 'Rabat', 'Agdal', 'Ingénieur', 4, 'retrait', 'autre', false],
    ];

    public function run(): void
    {
        $moisCourant = CarbonImmutable::now()->startOfMonth();

        DB::transaction(function () use ($moisCourant) {
            foreach (self::CLIENTS as $rang => $client) {
                [$decalage, $telephone, $nom, $prenom, $sexe, $naissance, $ville, $quartier, $profession, $foyer, $mode, $canal, $consentement] = $client;

                $inscrit = $this->compte($telephone, $this->dateDuMois($moisCourant, $decalage, 3 + ($rang % 2) * 12, $rang), [
                    'nom' => $nom,
                    'prenom' => $prenom,
                    'date_naissance' => $naissance,
                    'sexe' => $sexe,
                    'cin' => 'DM'.substr($telephone, -4),
                    'email' => 'client'.substr($telephone, -3).'@demo.souk.ma',
                    'adresse' => ($rang + 1).' rue de la démonstration',
                    'ville' => $ville,
                    'role' => 'client',
                ]);

                if ($inscrit && ! $inscrit->client()->exists()) {
                    $inscrit->client()->create([
                        'quartier' => $quartier,
                        'profession' => $profession,
                        'taille_foyer' => $foyer,
                        'mode_reception_prefere' => $mode,
                        'canal_decouverte' => $canal,
                        'consentement_donnees' => $consentement,
                        'date_consentement' => $inscrit->created_at,
                    ]);
                }
            }

            $fournisseur = $this->compte('0600000010', $this->dateDuMois($moisCourant, 1, 18, 20), [
                'nom' => 'Ouazzani',
                'prenom' => 'Brahim',
                'cin' => 'AB100010',
                'email' => 'ferme.souss@souk.ma',
                'ville' => 'Taroudant',
                'role' => 'fournisseur',
            ]);

            if ($fournisseur && ! $fournisseur->fournisseur()->exists()) {
                $fournisseur->fournisseur()->create([
                    'type' => 'cultivateur',
                    'ville' => 'Taroudant',
                    'superficie_ha' => 8.00,
                    'cultures_principales' => 'agrumes, tomate',
                    'statut_validation' => 'en_attente',
                ]);
            }
        });
    }

    /**
     * Crée le compte s'il n'existe pas, avec sa date d'inscription.
     *
     * @param  array<string, mixed>  $attributs
     */
    private function compte(string $telephone, CarbonImmutable $inscritLe, array $attributs): ?Utilisateur
    {
        $existant = Utilisateur::where('telephone', $telephone)->first();

        if ($existant) {
            return $existant;
        }

        $utilisateur = new Utilisateur($attributs + [
            'telephone' => $telephone,
            'mot_de_passe' => self::MOT_DE_PASSE,
            'marche_id' => null,
            'statut' => 'actif',
        ]);
        $utilisateur->forceFill([
            'created_at' => $inscritLe->toDateTimeString(),
            'updated_at' => $inscritLe->toDateTimeString(),
        ])->save();

        return $utilisateur;
    }

    /**
     * Date du mois (décalage) au jour donné, 10 h. Une date encore future du
     * mois courant est ramenée au 1er du mois : valeur stable (idempotence).
     */
    private function dateDuMois(CarbonImmutable $moisCourant, int $decalage, int $jour, int $rang): CarbonImmutable
    {
        $date = $moisCourant->subMonthsNoOverflow($decalage)->addDays($jour - 1)->setTime(10, 0);

        return $date->isFuture() ? $moisCourant->addMinutes(5 + $rang) : $date;
    }
}
