<?php

namespace Tests\Feature;

use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class AuthentificationTest extends TestCase
{
    use DatabaseTransactions;

    private function inscriptionMarchand(array $surcharge = []): array
    {
        return array_merge([
            'nom' => 'Test',
            'prenom' => 'Marchand',
            'telephone' => '0611111111',
            'email' => 'marchand.test@souk.ma',
            'cin' => 'AB999999',
            'mot_de_passe' => 'MotDePasse123!',
            'mot_de_passe_confirmation' => 'MotDePasse123!',
            'role' => 'marchand',
            'marche_id' => 1,
        ], $surcharge);
    }

    public function test_un_marchand_doit_avoir_un_marche(): void
    {
        $reponse = $this->postJson('/api/auth/inscription', $this->inscriptionMarchand([
            'marche_id' => null,
        ]));

        $reponse->assertStatus(422)->assertJsonPath('code', 'validation');
        $this->assertArrayHasKey('marche_id', $reponse->json('details'));
    }

    public function test_inscription_chiffre_le_cin_et_calcule_le_hash(): void
    {
        $this->postJson('/api/auth/inscription', $this->inscriptionMarchand())
            ->assertCreated()
            ->assertJsonPath('utilisateur.role', 'marchand');

        $brut = DB::table('utilisateurs')->where('telephone', '0611111111')->first();

        $this->assertNotSame('AB999999', $brut->cin);
        $this->assertSame(Utilisateur::hacherCin('AB999999'), $brut->cin_hash);
        $this->assertSame(64, strlen($brut->cin_hash));

        // Le CIN en clair n'est jamais exposé par l'API.
        $this->getJson('/api/auth/moi')->assertStatus(401);
    }

    public function test_un_cin_deja_utilise_est_refuse(): void
    {
        $this->postJson('/api/auth/inscription', $this->inscriptionMarchand())->assertCreated();

        $this->postJson('/api/auth/inscription', $this->inscriptionMarchand([
            'telephone' => '0622222222',
            'email' => 'autre@souk.ma',
        ]))->assertStatus(422)->assertJsonPath('code', 'validation');
    }

    public function test_inscription_d_un_fournisseur_cree_un_profil_en_attente(): void
    {
        $this->postJson('/api/auth/inscription', [
            'nom' => 'Ferme',
            'prenom' => 'Beldi',
            'telephone' => '0633333333',
            'mot_de_passe' => 'MotDePasse123!',
            'mot_de_passe_confirmation' => 'MotDePasse123!',
            'role' => 'fournisseur',
            'fournisseur' => [
                'type' => 'ferme',
                'ville' => 'Berkane',
                'superficie_ha' => 4.5,
                'cultures_principales' => 'tomate',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('utilisateur.fournisseur.statut_validation', 'en_attente')
            ->assertJsonPath('utilisateur.fournisseur.type', 'ferme');
    }

    public function test_connexion_emet_un_jeton_avec_les_claims_attendus(): void
    {
        $this->postJson('/api/auth/inscription', $this->inscriptionMarchand())->assertCreated();

        $reponse = $this->postJson('/api/auth/connexion', [
            'telephone' => '0611111111',
            'mot_de_passe' => 'MotDePasse123!',
        ])->assertOk();

        $jeton = $reponse->json('jeton');
        $this->assertNotEmpty($jeton);

        $charge = JWTAuth::setToken($jeton)->getPayload();

        $this->assertSame('marchand', $charge->get('role'));
        $this->assertSame('1', (string) $charge->get('marche_id'));
        $this->assertSame('actif', $charge->get('statut'));
        $this->assertNotEmpty((string) $charge->get('sub'));

        $this->withHeader('Authorization', 'Bearer '.$jeton)
            ->getJson('/api/auth/moi')
            ->assertOk()
            ->assertJsonPath('utilisateur.telephone', '0611111111');
    }

    public function test_connexion_par_email(): void
    {
        $this->postJson('/api/auth/inscription', $this->inscriptionMarchand())->assertCreated();

        $this->postJson('/api/auth/connexion', [
            'email' => 'marchand.test@souk.ma',
            'mot_de_passe' => 'MotDePasse123!',
        ])->assertOk()->assertJsonStructure(['jeton']);
    }

    public function test_mot_de_passe_incorrect(): void
    {
        $this->postJson('/api/auth/inscription', $this->inscriptionMarchand())->assertCreated();

        $this->postJson('/api/auth/connexion', [
            'telephone' => '0611111111',
            'mot_de_passe' => 'mauvais',
        ])->assertStatus(401)->assertJsonPath('code', 'identifiants_invalides');
    }

    public function test_un_compte_suspendu_ne_peut_pas_se_connecter(): void
    {
        $this->postJson('/api/auth/inscription', $this->inscriptionMarchand())->assertCreated();

        Utilisateur::where('telephone', '0611111111')->update(['statut' => 'suspendu']);

        $this->postJson('/api/auth/connexion', [
            'telephone' => '0611111111',
            'mot_de_passe' => 'MotDePasse123!',
        ])->assertStatus(403)->assertJsonPath('code', 'compte_suspendu');
    }
}
