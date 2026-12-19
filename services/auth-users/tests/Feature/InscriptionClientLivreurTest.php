<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Livreur;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InscriptionClientLivreurTest extends TestCase
{
    use DatabaseTransactions;

    private function inscriptionClient(array $surcharge = []): array
    {
        return array_replace_recursive([
            'nom' => 'Idrissi',
            'prenom' => 'Amina',
            'date_naissance' => now()->subYears(30)->format('Y-m-d'),
            'sexe' => 'femme',
            'cin' => fake()->unique()->numerify('CL######'),
            'telephone' => fake()->unique()->numerify('07########'),
            'email' => fake()->unique()->numerify('client#####@test.souk.ma'),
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
        ], $surcharge);
    }

    private function inscriptionLivreur(array $surcharge = []): array
    {
        return array_replace_recursive([
            'nom' => 'Tazi',
            'prenom' => 'Karim',
            'telephone' => fake()->unique()->numerify('07########'),
            'mot_de_passe' => 'MotDePasse123!',
            'mot_de_passe_confirmation' => 'MotDePasse123!',
            'role' => 'livreur',
            'marche_id' => 1,
            'livreur' => [
                'type_vehicule' => 'moto',
                'zone_livraison' => 'Maârif, Gauthier',
            ],
        ], $surcharge);
    }

    // ---------------------------------------------------------------- client

    public function test_inscription_d_un_client_complet_cree_le_profil_et_horodate_le_consentement(): void
    {
        $donnees = $this->inscriptionClient();

        $reponse = $this->postJson('/api/auth/inscription', $donnees)
            ->assertCreated()
            ->assertJsonPath('utilisateur.role', 'client')
            ->assertJsonPath('utilisateur.statut', 'actif')
            ->assertJsonPath('utilisateur.marche_id', null)
            ->assertJsonPath('utilisateur.prenom', 'Amina')
            ->assertJsonPath('utilisateur.sexe', 'femme')
            ->assertJsonPath('utilisateur.client.quartier', 'Maârif')
            ->assertJsonPath('utilisateur.client.taille_foyer', 4)
            ->assertJsonPath('utilisateur.client.mode_reception_prefere', 'livraison')
            ->assertJsonPath('utilisateur.client.canal_decouverte', 'reseaux_sociaux')
            ->assertJsonPath('utilisateur.client.consentement_donnees', true)
            ->assertJsonPath('utilisateur.livreur', null)
            ->assertJsonMissingPath('utilisateur.cin');

        $this->assertNotNull($reponse->json('utilisateur.client.date_consentement'));

        $utilisateur = Utilisateur::where('telephone', $donnees['telephone'])->firstOrFail();
        $this->assertSame(Utilisateur::hacherCin($donnees['cin']), $utilisateur->cin_hash);

        $profil = Client::where('utilisateur_id', $utilisateur->id)->firstOrFail();
        $this->assertTrue($profil->consentement_donnees);
        $this->assertNotNull($profil->date_consentement);
        $this->assertTrue($profil->date_consentement->between(now()->subMinute(), now()->addMinute()));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function champsObligatoiresDuClient(): array
    {
        return [
            'prenom' => ['prenom'],
            'date_naissance' => ['date_naissance'],
            'sexe' => ['sexe'],
            'cin' => ['cin'],
            'adresse' => ['adresse'],
            'ville' => ['ville'],
            'quartier' => ['client.quartier'],
        ];
    }

    #[DataProvider('champsObligatoiresDuClient')]
    public function test_un_client_sans_information_obligatoire_est_refuse(string $champ): void
    {
        $donnees = $this->inscriptionClient();
        data_forget($donnees, $champ);

        $reponse = $this->postJson('/api/auth/inscription', $donnees)
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->assertArrayHasKey($champ, $reponse->json('details'));
        $this->assertDatabaseMissing('utilisateurs', ['telephone' => $donnees['telephone']]);
    }

    public function test_un_client_sans_profil_est_refuse(): void
    {
        $donnees = $this->inscriptionClient();
        unset($donnees['client']);

        $reponse = $this->postJson('/api/auth/inscription', $donnees)->assertStatus(422);

        $this->assertArrayHasKey('client', $reponse->json('details'));
    }

    public function test_un_client_avec_un_cin_deja_utilise_est_refuse(): void
    {
        $premier = $this->inscriptionClient();
        $this->postJson('/api/auth/inscription', $premier)->assertCreated();

        // Même CIN, saisi avec espaces et en minuscules : la normalisation le reconnaît.
        $reponse = $this->postJson('/api/auth/inscription', $this->inscriptionClient([
            'cin' => ' '.strtolower(substr($premier['cin'], 0, 2)).' '.substr($premier['cin'], 2),
        ]))->assertStatus(422)->assertJsonPath('code', 'validation');

        $this->assertSame(['Ce CIN est déjà utilisé par un autre compte.'], $reponse->json('details.cin'));
    }

    public function test_un_client_avec_un_telephone_deja_utilise_est_refuse(): void
    {
        $premier = $this->inscriptionClient();
        $this->postJson('/api/auth/inscription', $premier)->assertCreated();

        $reponse = $this->postJson('/api/auth/inscription', $this->inscriptionClient([
            'telephone' => $premier['telephone'],
        ]))->assertStatus(422);

        $this->assertSame(['Ce téléphone est déjà utilisé.'], $reponse->json('details.telephone'));
    }

    public function test_un_client_qui_refuse_le_consentement_est_refuse(): void
    {
        $donnees = $this->inscriptionClient(['client' => ['consentement_donnees' => false]]);

        $reponse = $this->postJson('/api/auth/inscription', $donnees)->assertStatus(422);

        $this->assertArrayHasKey('client.consentement_donnees', $reponse->json('details'));
        $this->assertDatabaseMissing('utilisateurs', ['telephone' => $donnees['telephone']]);
    }

    public function test_les_valeurs_du_profil_client_sont_controlees(): void
    {
        $reponse = $this->postJson('/api/auth/inscription', $this->inscriptionClient([
            'client' => [
                'taille_foyer' => 0,
                'mode_reception_prefere' => 'drone',
                'canal_decouverte' => 'television',
            ],
        ]))->assertStatus(422);

        $this->assertArrayHasKey('client.taille_foyer', $reponse->json('details'));
        $this->assertArrayHasKey('client.mode_reception_prefere', $reponse->json('details'));
        $this->assertArrayHasKey('client.canal_decouverte', $reponse->json('details'));
    }

    public function test_un_client_n_est_rattache_a_aucun_marche(): void
    {
        $this->postJson('/api/auth/inscription', $this->inscriptionClient(['marche_id' => 3]))
            ->assertCreated()
            ->assertJsonPath('utilisateur.marche_id', null);
    }

    // --------------------------------------------------------------- livreur

    public function test_inscription_d_un_livreur_cree_un_profil_en_attente(): void
    {
        $donnees = $this->inscriptionLivreur();

        $this->postJson('/api/auth/inscription', $donnees)
            ->assertCreated()
            ->assertJsonPath('utilisateur.role', 'livreur')
            ->assertJsonPath('utilisateur.marche_id', '1')
            ->assertJsonPath('utilisateur.statut', 'actif')
            ->assertJsonPath('utilisateur.livreur.type_vehicule', 'moto')
            ->assertJsonPath('utilisateur.livreur.zone_livraison', 'Maârif, Gauthier')
            ->assertJsonPath('utilisateur.livreur.statut_validation', 'en_attente')
            ->assertJsonPath('utilisateur.livreur.valide_par', null)
            ->assertJsonPath('utilisateur.client', null);

        $utilisateur = Utilisateur::where('telephone', $donnees['telephone'])->firstOrFail();
        $this->assertSame('en_attente', Livreur::where('utilisateur_id', $utilisateur->id)->value('statut_validation'));
    }

    public function test_un_livreur_doit_avoir_un_marche(): void
    {
        $reponse = $this->postJson('/api/auth/inscription', $this->inscriptionLivreur(['marche_id' => null]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->assertArrayHasKey('marche_id', $reponse->json('details'));
    }

    public function test_un_livreur_sans_profil_est_refuse(): void
    {
        $donnees = $this->inscriptionLivreur();
        unset($donnees['livreur']);

        $reponse = $this->postJson('/api/auth/inscription', $donnees)->assertStatus(422);

        $this->assertArrayHasKey('livreur', $reponse->json('details'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function vehiculesInterdits(): array
    {
        return [
            'voiture' => ['voiture'],
            'camion' => ['camion'],
            'trottinette' => ['trottinette'],
            'majuscules' => ['MOTO'],
        ];
    }

    #[DataProvider('vehiculesInterdits')]
    public function test_seuls_le_velo_et_la_moto_sont_acceptes(string $vehicule): void
    {
        $reponse = $this->postJson('/api/auth/inscription', $this->inscriptionLivreur([
            'livreur' => ['type_vehicule' => $vehicule],
        ]))->assertStatus(422);

        $this->assertArrayHasKey('livreur.type_vehicule', $reponse->json('details'));
    }

    public function test_un_livreur_a_velo_est_accepte(): void
    {
        $this->postJson('/api/auth/inscription', $this->inscriptionLivreur([
            'livreur' => ['type_vehicule' => 'velo'],
        ]))->assertCreated()->assertJsonPath('utilisateur.livreur.type_vehicule', 'velo');
    }

    // --------------------------------------------------------- rôles réservés

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesReserves(): array
    {
        return [
            'admin' => ['admin'],
            'responsable' => ['responsable'],
        ];
    }

    #[DataProvider('rolesReserves')]
    public function test_admin_et_responsable_ne_peuvent_pas_s_inscrire(string $role): void
    {
        $donnees = $this->inscriptionLivreur(['role' => $role]);

        $reponse = $this->postJson('/api/auth/inscription', $donnees)
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->assertArrayHasKey('role', $reponse->json('details'));
        $this->assertDatabaseMissing('utilisateurs', ['telephone' => $donnees['telephone']]);
    }

    // -------------------------------------------------------------- connexion

    public function test_connexion_d_un_client_emet_le_claim_role_client(): void
    {
        $donnees = $this->inscriptionClient();
        $this->postJson('/api/auth/inscription', $donnees)->assertCreated();

        $reponse = $this->postJson('/api/auth/connexion', [
            'email' => $donnees['email'],
            'mot_de_passe' => 'MotDePasse123!',
        ])->assertOk()->assertJsonPath('utilisateur.client.quartier', 'Maârif');

        $charge = JWTAuth::setToken($reponse->json('jeton'))->getPayload();

        $this->assertSame('client', $charge->get('role'));
        $this->assertNull($charge->get('marche_id'));
        $this->assertSame('actif', $charge->get('statut'));
    }

    public function test_un_livreur_en_attente_peut_se_connecter_et_voit_son_statut(): void
    {
        $donnees = $this->inscriptionLivreur();
        $this->postJson('/api/auth/inscription', $donnees)->assertCreated();

        $reponse = $this->postJson('/api/auth/connexion', [
            'telephone' => $donnees['telephone'],
            'mot_de_passe' => 'MotDePasse123!',
        ])->assertOk()->assertJsonPath('utilisateur.livreur.statut_validation', 'en_attente');

        $jeton = $reponse->json('jeton');
        $charge = JWTAuth::setToken($jeton)->getPayload();

        $this->assertSame('livreur', $charge->get('role'));
        $this->assertSame('1', (string) $charge->get('marche_id'));

        $this->withHeader('Authorization', 'Bearer '.$jeton)
            ->getJson('/api/auth/moi')
            ->assertOk()
            ->assertJsonPath('utilisateur.role', 'livreur')
            ->assertJsonPath('utilisateur.livreur.statut_validation', 'en_attente')
            ->assertJsonPath('utilisateur.livreur.type_vehicule', 'moto');
    }

    // --------------------------------------------------------- vue d'analyse

    public function test_la_vue_d_analyse_n_expose_aucune_colonne_identifiante(): void
    {
        $colonnes = collect(DB::select(
            'SELECT COLUMN_NAME AS nom FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
             ORDER BY ORDINAL_POSITION',
            ['v_clients_analyse'],
        ))->pluck('nom')->all();

        $this->assertSame([
            'client_id',
            'tranche_age',
            'sexe',
            'ville',
            'quartier',
            'profession',
            'taille_foyer',
            'mode_reception_prefere',
            'canal_decouverte',
            'created_at',
        ], $colonnes);

        $identifiantes = [
            'nom', 'prenom', 'cin', 'cin_hash', 'telephone', 'email', 'adresse',
            'date_naissance', 'utilisateur_id', 'mot_de_passe',
        ];

        $this->assertSame([], array_values(array_intersect($identifiantes, $colonnes)));
    }

    public function test_la_vue_d_analyse_calcule_la_tranche_d_age(): void
    {
        $donnees = $this->inscriptionClient(['date_naissance' => now()->subYears(30)->format('Y-m-d')]);
        $this->postJson('/api/auth/inscription', $donnees)->assertCreated();

        $utilisateur = Utilisateur::where('telephone', $donnees['telephone'])->firstOrFail();
        $clientId = Client::where('utilisateur_id', $utilisateur->id)->value('id');

        $ligne = DB::table('v_clients_analyse')->where('client_id', $clientId)->first();

        $this->assertNotNull($ligne);
        $this->assertSame('26-35', $ligne->tranche_age);
        $this->assertSame('femme', $ligne->sexe);
        $this->assertSame('Maârif', $ligne->quartier);
    }
}
