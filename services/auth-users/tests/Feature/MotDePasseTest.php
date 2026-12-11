<?php

namespace Tests\Feature;

use App\Models\ReinitialisationMotDePasse;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MotDePasseTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Aucun canal SMS en phase 2 : le jeton est exposé en développement.
        config(['souk.expose_jeton_reinitialisation' => true]);
    }

    private function creerCompte(): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Oubli',
            'prenom' => 'MotDePasse',
            'telephone' => '0677777777',
            'email' => 'oubli@souk.ma',
            'mot_de_passe' => 'AncienMotDePasse123!',
            'role' => 'marchand',
            'marche_id' => 1,
            'statut' => 'actif',
        ]);
    }

    public function test_parcours_complet_de_reinitialisation(): void
    {
        $this->creerCompte();

        $demande = $this->postJson('/api/auth/mot-de-passe/oubli', [
            'telephone' => '0677777777',
        ])->assertOk();

        $jeton = $demande->json('jeton_reinitialisation');
        $this->assertNotEmpty($jeton);

        $ligne = ReinitialisationMotDePasse::find('0677777777');
        $this->assertNotNull($ligne);
        $this->assertNotSame($jeton, $ligne->token, 'Le jeton doit être stocké haché.');

        $this->postJson('/api/auth/mot-de-passe/reinitialiser', [
            'telephone' => '0677777777',
            'jeton' => $jeton,
            'nouveau_mot_de_passe' => 'NouveauMotDePasse123!',
            'nouveau_mot_de_passe_confirmation' => 'NouveauMotDePasse123!',
        ])->assertOk()->assertJsonPath('statut', 'mot_de_passe_reinitialise');

        $this->assertNull(ReinitialisationMotDePasse::find('0677777777'));

        $this->postJson('/api/auth/connexion', [
            'telephone' => '0677777777',
            'mot_de_passe' => 'NouveauMotDePasse123!',
        ])->assertOk();

        $this->postJson('/api/auth/connexion', [
            'telephone' => '0677777777',
            'mot_de_passe' => 'AncienMotDePasse123!',
        ])->assertStatus(401);
    }

    public function test_un_jeton_invalide_est_refuse(): void
    {
        $this->creerCompte();

        $this->postJson('/api/auth/mot-de-passe/oubli', ['telephone' => '0677777777'])->assertOk();

        $this->postJson('/api/auth/mot-de-passe/reinitialiser', [
            'telephone' => '0677777777',
            'jeton' => 'mauvais-jeton',
            'nouveau_mot_de_passe' => 'NouveauMotDePasse123!',
            'nouveau_mot_de_passe_confirmation' => 'NouveauMotDePasse123!',
        ])->assertStatus(422)->assertJsonPath('code', 'jeton_reinitialisation_invalide');
    }

    public function test_un_telephone_inconnu_ne_revele_rien(): void
    {
        $reponse = $this->postJson('/api/auth/mot-de-passe/oubli', [
            'telephone' => '0699999999',
        ])->assertOk();

        $this->assertNull($reponse->json('jeton_reinitialisation'));
        $this->assertNull(ReinitialisationMotDePasse::find('0699999999'));
    }
}
