<?php

namespace Tests\Feature;

use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class InterneUtilisateurTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['souk.service_token' => 'jeton-service-test']);
    }

    private function compte(string $role, array $attributs = []): Utilisateur
    {
        return Utilisateur::create(array_merge([
            'nom' => 'Bennani',
            'prenom' => 'Salma',
            'date_naissance' => '1990-04-12',
            'sexe' => 'femme',
            'cin' => fake()->unique()->numerify('IN######'),
            'telephone' => fake()->unique()->numerify('07########'),
            'email' => fake()->unique()->numerify('interne####@test.souk.ma'),
            'adresse' => '4 rue des Orangers',
            'ville' => 'Fès',
            'mot_de_passe' => 'MotDePasse123!',
            'role' => $role,
            'marche_id' => in_array($role, ['responsable', 'marchand', 'livreur'], true) ? 1 : null,
            'statut' => 'actif',
        ], $attributs));
    }

    private function service(): array
    {
        return ['X-Service-Token' => 'jeton-service-test'];
    }

    public function test_client_interne_expose_seulement_nom_prenom_telephone_ville(): void
    {
        $client = $this->compte('client');

        $reponse = $this->withHeaders($this->service())
            ->getJson('/interne/clients/'.$client->id)
            ->assertOk()
            ->assertJsonPath('client.id', (string) $client->id)
            ->assertJsonPath('client.prenom', 'Salma')
            ->assertJsonPath('client.nom', 'Bennani')
            ->assertJsonPath('client.ville', 'Fès')
            ->assertJsonPath('client.telephone', $client->telephone);

        $this->assertEqualsCanonicalizing(
            ['id', 'prenom', 'nom', 'telephone', 'ville', 'statut'],
            array_keys($reponse->json('client')),
        );

        $corps = $reponse->getContent();
        $this->assertStringNotContainsString($client->email, $corps);
        $this->assertStringNotContainsString('rue des Orangers', $corps);
        $this->assertStringNotContainsString((string) $client->getRawOriginal('cin'), $corps);
    }

    public function test_client_interne_exige_le_jeton_de_service(): void
    {
        $client = $this->compte('client');

        $this->getJson('/interne/clients/'.$client->id)
            ->assertUnauthorized()
            ->assertJsonPath('code', 'jeton_service_invalide');

        $this->withHeaders(['X-Service-Token' => 'mauvais'])
            ->getJson('/interne/clients/'.$client->id)
            ->assertUnauthorized();
    }

    public function test_client_interne_404_pour_un_autre_role(): void
    {
        $marchand = $this->compte('marchand');

        $this->withHeaders($this->service())
            ->getJson('/interne/clients/'.$marchand->id)
            ->assertNotFound()
            ->assertJsonPath('code', 'client_introuvable');
    }

    public function test_marchand_interne_donne_son_marche(): void
    {
        $marchand = $this->compte('marchand', ['marche_id' => 1]);

        $this->withHeaders($this->service())
            ->getJson('/interne/marchands/'.$marchand->id)
            ->assertOk()
            ->assertExactJson(['marchand' => [
                'id' => (string) $marchand->id,
                'prenom' => 'Salma',
                'nom' => 'Bennani',
                'marche_id' => '1',
                'statut' => 'actif',
            ]]);

        $client = $this->compte('client');

        $this->withHeaders($this->service())
            ->getJson('/interne/marchands/'.$client->id)
            ->assertNotFound()
            ->assertJsonPath('code', 'marchand_introuvable');
    }

    public function test_livreur_interne_donne_validation_marche_et_contact_sans_cin_ni_email(): void
    {
        $livreur = $this->compte('livreur');
        $livreur->livreur()->create(['type_vehicule' => 'moto', 'statut_validation' => 'valide']);

        $reponse = $this->withHeaders($this->service())
            ->getJson('/interne/livreurs/'.$livreur->id)
            ->assertOk()
            ->assertJsonPath('livreur.statut_validation', 'valide')
            ->assertJsonPath('livreur.marche_id', '1')
            ->assertJsonPath('livreur.prenom', 'Salma')
            ->assertJsonPath('livreur.telephone', $livreur->telephone);

        $this->assertEqualsCanonicalizing(
            ['id', 'prenom', 'nom', 'telephone', 'marche_id', 'statut', 'statut_validation', 'type_vehicule'],
            array_keys($reponse->json('livreur')),
        );

        $corps = $reponse->getContent();
        $this->assertStringNotContainsString($livreur->email, $corps);
        $this->assertStringNotContainsString((string) $livreur->getRawOriginal('cin'), $corps);
        $this->assertStringNotContainsString('cin', $corps);
    }

    public function test_livreur_interne_exige_le_jeton_et_404_pour_un_autre_role(): void
    {
        $livreur = $this->compte('livreur');
        $livreur->livreur()->create(['type_vehicule' => 'velo']);

        $this->getJson('/interne/livreurs/'.$livreur->id)->assertUnauthorized();

        $this->withHeaders($this->service())
            ->getJson('/interne/livreurs/'.$this->compte('client')->id)
            ->assertNotFound()
            ->assertJsonPath('code', 'livreur_introuvable');

        $this->withHeaders($this->service())
            ->getJson('/interne/livreurs/'.$livreur->id)
            ->assertOk()
            ->assertJsonPath('livreur.statut_validation', 'en_attente');
    }
}
