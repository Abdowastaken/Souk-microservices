<?php

namespace Tests\Feature;

use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfilClientTest extends TestCase
{
    use DatabaseTransactions;

    private function client(): Utilisateur
    {
        $telephone = fake()->unique()->numerify('07########');

        $this->postJson('/api/auth/inscription', [
            'nom' => 'Idrissi',
            'prenom' => 'Amina',
            'date_naissance' => now()->subYears(30)->format('Y-m-d'),
            'sexe' => 'femme',
            'cin' => fake()->unique()->numerify('PR######'),
            'telephone' => $telephone,
            'email' => fake()->unique()->numerify('profil#####@test.souk.ma'),
            'adresse' => '12 rue Ibn Battouta',
            'ville' => 'Casablanca',
            'mot_de_passe' => 'MotDePasse123!',
            'mot_de_passe_confirmation' => 'MotDePasse123!',
            'role' => 'client',
            'client' => [
                'quartier' => 'Maârif',
                'profession' => 'Enseignante',
                'taille_foyer' => 4,
                'mode_reception_prefere' => 'livraison',
                'canal_decouverte' => 'reseaux_sociaux',
                'consentement_donnees' => true,
            ],
        ])->assertCreated();

        return Utilisateur::with('client')->where('telephone', $telephone)->firstOrFail();
    }

    private function autreCompte(string $role): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Autre',
            'telephone' => fake()->unique()->numerify('05########'),
            'mot_de_passe' => 'MotDePasse123!',
            'role' => $role,
            'marche_id' => in_array($role, ['responsable', 'marchand', 'livreur'], true) ? 1 : null,
            'statut' => 'actif',
        ]);
    }

    private function entetes(Utilisateur $utilisateur): array
    {
        return ['Authorization' => 'Bearer '.JWTAuth::fromUser($utilisateur)];
    }

    private function dansLaVueAnalyse(Utilisateur $client): bool
    {
        return DB::table('v_clients_analyse')->where('client_id', $client->client->id)->exists();
    }

    // ------------------------------------------------------------------ profil

    public function test_un_client_modifie_ses_coordonnees_et_son_profil(): void
    {
        $client = $this->client();
        $nouveauTelephone = fake()->unique()->numerify('07########');

        $reponse = $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/profil', [
                'telephone' => $nouveauTelephone,
                'email' => 'nouvel.email.'.uniqid().'@test.souk.ma',
                'adresse' => '5 avenue Hassan II',
                'ville' => 'Rabat',
                'client' => [
                    'quartier' => 'Agdal',
                    'profession' => null,
                    'taille_foyer' => 2,
                    'mode_reception_prefere' => 'retrait',
                    'canal_decouverte' => 'publicite',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('utilisateur.telephone', $nouveauTelephone)
            ->assertJsonPath('utilisateur.adresse', '5 avenue Hassan II')
            ->assertJsonPath('utilisateur.ville', 'Rabat')
            ->assertJsonPath('utilisateur.nom', 'Idrissi')
            ->assertJsonPath('utilisateur.client.quartier', 'Agdal')
            ->assertJsonPath('utilisateur.client.profession', null)
            ->assertJsonPath('utilisateur.client.taille_foyer', 2)
            ->assertJsonPath('utilisateur.client.mode_reception_prefere', 'retrait')
            ->assertJsonPath('utilisateur.client.canal_decouverte', 'publicite')
            ->assertJsonPath('utilisateur.client.consentement_donnees', true);

        $this->assertArrayNotHasKey('cin', $reponse->json('utilisateur'));
        $this->assertArrayNotHasKey('cin_hash', $reponse->json('utilisateur'));
        $this->assertStringNotContainsString((string) $client->cin_hash, $reponse->getContent());

        $client->refresh();
        $this->assertSame('Rabat', $client->ville);
        $this->assertSame('Agdal', $client->client->quartier);
    }

    public function test_une_modification_partielle_ne_touche_que_les_champs_envoyes(): void
    {
        $client = $this->client();

        $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/profil', ['client' => ['quartier' => 'Gauthier']])
            ->assertOk()
            ->assertJsonPath('utilisateur.client.quartier', 'Gauthier')
            ->assertJsonPath('utilisateur.client.profession', 'Enseignante')
            ->assertJsonPath('utilisateur.ville', 'Casablanca')
            ->assertJsonPath('utilisateur.telephone', $client->telephone);
    }

    public function test_garder_son_propre_telephone_et_son_email_est_accepte(): void
    {
        $client = $this->client();

        $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/profil', ['telephone' => $client->telephone, 'email' => $client->email])
            ->assertOk();
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function champsNonModifiables(): array
    {
        return [
            'nom' => ['nom', 'Autre'],
            'prenom' => ['prenom', 'Autre'],
            'date_naissance' => ['date_naissance', '1990-01-01'],
            'sexe' => ['sexe', 'homme'],
            'cin' => ['cin', 'ZZ123456'],
            'role' => ['role', 'admin'],
            'marche_id' => ['marche_id', 1],
            'consentement' => ['client.consentement_donnees', false],
        ];
    }

    #[DataProvider('champsNonModifiables')]
    public function test_les_champs_d_identite_ne_sont_pas_modifiables(string $champ, mixed $valeur): void
    {
        $client = $this->client();
        $avant = DB::table('utilisateurs')->where('id', $client->id)->first();

        $donnees = ['ville' => 'Fès'];
        data_set($donnees, $champ, $valeur);

        $reponse = $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/profil', $donnees)
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->assertArrayHasKey($champ, $reponse->json('details'));

        // Rien n'est modifié, pas même la ville envoyée avec.
        $this->assertEquals($avant, DB::table('utilisateurs')->where('id', $client->id)->first());
    }

    public function test_un_telephone_deja_utilise_est_refuse(): void
    {
        $client = $this->client();
        $autre = $this->autreCompte('marchand');

        $reponse = $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/profil', ['telephone' => $autre->telephone])
            ->assertStatus(422);

        $this->assertSame(['Ce téléphone est déjà utilisé.'], $reponse->json('details.telephone'));
    }

    public function test_un_email_deja_utilise_est_refuse(): void
    {
        $client = $this->client();
        $autre = $this->client();

        $reponse = $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/profil', ['email' => $autre->email])
            ->assertStatus(422);

        $this->assertArrayHasKey('email', $reponse->json('details'));
    }

    public function test_les_valeurs_invalides_ou_vides_sont_refusees(): void
    {
        $client = $this->client();

        $reponse = $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/profil', [
                'ville' => '',
                'client' => ['taille_foyer' => 31, 'mode_reception_prefere' => 'drone'],
            ])
            ->assertStatus(422);

        foreach (['ville', 'client.taille_foyer', 'client.mode_reception_prefere'] as $champ) {
            $this->assertArrayHasKey($champ, $reponse->json('details'));
        }

        $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/profil', [])
            ->assertStatus(422)
            ->assertJsonStructure(['details' => ['profil']]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesNonClients(): array
    {
        return [
            'marchand' => ['marchand'],
            'fournisseur' => ['fournisseur'],
            'livreur' => ['livreur'],
            'admin' => ['admin'],
            'responsable' => ['responsable'],
        ];
    }

    #[DataProvider('rolesNonClients')]
    public function test_les_autres_roles_recoivent_403(string $role): void
    {
        $compte = $this->autreCompte($role);

        $this->withHeaders($this->entetes($compte))
            ->putJson('/api/auth/moi/profil', ['ville' => 'Fès'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');

        $this->withHeaders($this->entetes($compte))
            ->postJson('/api/auth/moi/mot-de-passe', [
                'ancien_mot_de_passe' => 'MotDePasse123!',
                'mot_de_passe' => 'NouveauMotDePasse1!',
                'mot_de_passe_confirmation' => 'NouveauMotDePasse1!',
            ])
            ->assertStatus(403);

        $this->withHeaders($this->entetes($compte))
            ->putJson('/api/auth/moi/consentement', ['consentement_donnees' => false])
            ->assertStatus(403);

        $this->flushHeaders()->putJson('/api/auth/moi/profil', ['ville' => 'Fès'])->assertStatus(401);
    }

    // ------------------------------------------------------------ mot de passe

    public function test_un_client_change_son_mot_de_passe(): void
    {
        $client = $this->client();

        $this->withHeaders($this->entetes($client))
            ->postJson('/api/auth/moi/mot-de-passe', [
                'ancien_mot_de_passe' => 'MotDePasse123!',
                'mot_de_passe' => 'NouveauMotDePasse1!',
                'mot_de_passe_confirmation' => 'NouveauMotDePasse1!',
            ])
            ->assertOk()
            ->assertJsonPath('statut', 'mot_de_passe_modifie');

        $this->assertTrue(Hash::check('NouveauMotDePasse1!', $client->fresh()->mot_de_passe));

        $this->postJson('/api/auth/connexion', ['telephone' => $client->telephone, 'mot_de_passe' => 'MotDePasse123!'])
            ->assertStatus(401);
        $this->postJson('/api/auth/connexion', ['telephone' => $client->telephone, 'mot_de_passe' => 'NouveauMotDePasse1!'])
            ->assertOk();
    }

    public function test_un_mauvais_ancien_mot_de_passe_est_refuse(): void
    {
        $client = $this->client();

        $reponse = $this->withHeaders($this->entetes($client))
            ->postJson('/api/auth/moi/mot-de-passe', [
                'ancien_mot_de_passe' => 'MauvaisMotDePasse!',
                'mot_de_passe' => 'NouveauMotDePasse1!',
                'mot_de_passe_confirmation' => 'NouveauMotDePasse1!',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->assertSame(['L\'ancien mot de passe est incorrect.'], $reponse->json('details.ancien_mot_de_passe'));
        $this->assertTrue(Hash::check('MotDePasse123!', $client->fresh()->mot_de_passe));
    }

    public function test_le_nouveau_mot_de_passe_suit_les_regles_de_l_inscription(): void
    {
        $client = $this->client();

        foreach ([
            ['mot_de_passe' => 'court', 'mot_de_passe_confirmation' => 'court'],
            ['mot_de_passe' => 'NouveauMotDePasse1!', 'mot_de_passe_confirmation' => 'Different1!'],
            ['mot_de_passe' => 'MotDePasse123!', 'mot_de_passe_confirmation' => 'MotDePasse123!'],
        ] as $nouveau) {
            $reponse = $this->withHeaders($this->entetes($client))
                ->postJson('/api/auth/moi/mot-de-passe', ['ancien_mot_de_passe' => 'MotDePasse123!'] + $nouveau)
                ->assertStatus(422);

            $this->assertArrayHasKey('mot_de_passe', $reponse->json('details'));
        }
    }

    // ------------------------------------------------------------- consentement

    public function test_le_retrait_du_consentement_sort_le_client_de_la_vue_d_analyse(): void
    {
        $client = $this->client();
        $this->assertTrue($this->dansLaVueAnalyse($client));

        $dateInitiale = $client->client->date_consentement;
        $this->travel(5)->minutes();

        $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/consentement', ['consentement_donnees' => false])
            ->assertOk()
            ->assertJsonPath('utilisateur.client.consentement_donnees', false);

        $client->refresh();
        $this->assertFalse($client->client->consentement_donnees);
        $this->assertTrue($client->client->date_consentement->greaterThan($dateInitiale));
        $this->assertFalse($this->dansLaVueAnalyse($client));

        $this->withHeaders($this->entetes($client))
            ->putJson('/api/auth/moi/consentement', ['consentement_donnees' => true])
            ->assertOk()
            ->assertJsonPath('utilisateur.client.consentement_donnees', true);

        $this->assertTrue($this->dansLaVueAnalyse($client->fresh('client')));
    }

    public function test_le_consentement_doit_etre_un_booleen(): void
    {
        $client = $this->client();

        foreach ([[], ['consentement_donnees' => 'peut-etre']] as $donnees) {
            $this->withHeaders($this->entetes($client))
                ->putJson('/api/auth/moi/consentement', $donnees)
                ->assertStatus(422)
                ->assertJsonStructure(['details' => ['consentement_donnees']]);
        }
    }
}
