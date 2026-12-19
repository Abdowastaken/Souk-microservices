<?php

namespace Tests\Feature;

use App\Models\Livreur;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LivreurValidationTest extends TestCase
{
    use DatabaseTransactions;

    /** Marchés fictifs, distincts du marché 1 des comptes de démonstration. */
    private const MARCHE_A = 9001;

    private const MARCHE_B = 9002;

    private function creerUtilisateur(string $role, ?int $marcheId = null): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Test',
            'telephone' => fake()->unique()->numerify('05########'),
            'mot_de_passe' => 'MotDePasse123!',
            'role' => $role,
            'marche_id' => $marcheId,
            'statut' => 'actif',
        ]);
    }

    private function entetes(Utilisateur $utilisateur): array
    {
        return ['Authorization' => 'Bearer '.JWTAuth::fromUser($utilisateur)];
    }

    private function livreurEnAttente(int $marcheId = self::MARCHE_A): Livreur
    {
        $compte = $this->creerUtilisateur('livreur', $marcheId);

        return $compte->livreur()->create([
            'type_vehicule' => 'velo',
            'statut_validation' => 'en_attente',
        ]);
    }

    // ------------------------------------------------------------------ admin

    public function test_un_administrateur_liste_et_valide_un_livreur(): void
    {
        $admin = $this->creerUtilisateur('admin');
        $livreurA = $this->livreurEnAttente(self::MARCHE_A);
        $livreurB = $this->livreurEnAttente(self::MARCHE_B);

        $enAttente = $this->withHeaders($this->entetes($admin))
            ->getJson('/api/auth/livreurs')
            ->assertOk()
            ->assertJsonPath('statut', 'en_attente')
            ->json('livreurs');

        $this->assertContains((string) $livreurA->id, array_column($enAttente, 'id'));
        $this->assertContains((string) $livreurB->id, array_column($enAttente, 'id'));

        $this->withHeaders($this->entetes($admin))
            ->postJson("/api/auth/livreurs/{$livreurB->id}/valider")
            ->assertOk()
            ->assertJsonPath('livreur.statut_validation', 'valide')
            ->assertJsonPath('livreur.valide_par', (string) $admin->id)
            ->assertJsonPath('livreur.motif_refus', null);

        $livreurB->refresh();
        $this->assertSame('valide', $livreurB->statut_validation);
        $this->assertSame((string) $admin->id, $livreurB->valide_par);
        $this->assertNotNull($livreurB->date_validation);

        $valides = $this->withHeaders($this->entetes($admin))
            ->getJson('/api/auth/livreurs?statut=valide')
            ->assertOk()
            ->json('livreurs');

        $this->assertContains((string) $livreurB->id, array_column($valides, 'id'));
        $this->assertNotContains((string) $livreurA->id, array_column($valides, 'id'));
    }

    public function test_un_administrateur_refuse_un_livreur_avec_un_motif_obligatoire(): void
    {
        $admin = $this->creerUtilisateur('admin');
        $livreur = $this->livreurEnAttente();

        $this->withHeaders($this->entetes($admin))
            ->postJson("/api/auth/livreurs/{$livreur->id}/refuser", [])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation')
            ->assertJsonStructure(['details' => ['motif_refus']]);

        $this->assertSame('en_attente', $livreur->fresh()->statut_validation);

        $this->withHeaders($this->entetes($admin))
            ->postJson("/api/auth/livreurs/{$livreur->id}/refuser", [
                'motif_refus' => 'Pièces du véhicule incomplètes',
            ])
            ->assertOk()
            ->assertJsonPath('livreur.statut_validation', 'refuse')
            ->assertJsonPath('livreur.motif_refus', 'Pièces du véhicule incomplètes')
            ->assertJsonPath('livreur.valide_par', (string) $admin->id);

        $this->assertNotNull($livreur->fresh()->date_validation);
    }

    public function test_un_statut_de_filtre_inconnu_est_refuse(): void
    {
        $admin = $this->creerUtilisateur('admin');

        $this->withHeaders($this->entetes($admin))
            ->getJson('/api/auth/livreurs?statut=suspendu')
            ->assertStatus(422);
    }

    public function test_un_livreur_inexistant_repond_404(): void
    {
        $admin = $this->creerUtilisateur('admin');

        $this->withHeaders($this->entetes($admin))
            ->postJson('/api/auth/livreurs/999999999/valider')
            ->assertStatus(404)
            ->assertJsonPath('code', 'ressource_introuvable');
    }

    // ------------------------------------------------------------ responsable

    public function test_un_responsable_valide_un_livreur_de_son_marche(): void
    {
        $responsable = $this->creerUtilisateur('responsable', self::MARCHE_A);
        $livreur = $this->livreurEnAttente(self::MARCHE_A);

        $this->withHeaders($this->entetes($responsable))
            ->postJson("/api/auth/livreurs/{$livreur->id}/valider")
            ->assertOk()
            ->assertJsonPath('livreur.statut_validation', 'valide')
            ->assertJsonPath('livreur.valide_par', (string) $responsable->id);

        $this->assertNotNull($livreur->fresh()->date_validation);
    }

    public function test_un_responsable_refuse_un_livreur_de_son_marche(): void
    {
        $responsable = $this->creerUtilisateur('responsable', self::MARCHE_A);
        $livreur = $this->livreurEnAttente(self::MARCHE_A);

        $this->withHeaders($this->entetes($responsable))
            ->postJson("/api/auth/livreurs/{$livreur->id}/refuser", ['motif_refus' => 'Zone non couverte'])
            ->assertOk()
            ->assertJsonPath('livreur.statut_validation', 'refuse')
            ->assertJsonPath('livreur.valide_par', (string) $responsable->id);
    }

    public function test_un_responsable_ne_traite_pas_un_livreur_d_un_autre_marche(): void
    {
        $responsable = $this->creerUtilisateur('responsable', self::MARCHE_A);
        $livreur = $this->livreurEnAttente(self::MARCHE_B);

        $this->withHeaders($this->entetes($responsable))
            ->postJson("/api/auth/livreurs/{$livreur->id}/valider")
            ->assertStatus(403)
            ->assertJsonPath('code', 'hors_perimetre');

        // Le périmètre est contrôlé avant le motif : 403 et non 422.
        $this->withHeaders($this->entetes($responsable))
            ->postJson("/api/auth/livreurs/{$livreur->id}/refuser", [])
            ->assertStatus(403)
            ->assertJsonPath('code', 'hors_perimetre');

        $this->withHeaders($this->entetes($responsable))
            ->postJson("/api/auth/livreurs/{$livreur->id}/refuser", ['motif_refus' => 'Tentative'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'hors_perimetre');

        $livreur->refresh();
        $this->assertSame('en_attente', $livreur->statut_validation);
        $this->assertNull($livreur->valide_par);
    }

    public function test_un_responsable_ne_liste_que_les_livreurs_de_son_marche(): void
    {
        $responsable = $this->creerUtilisateur('responsable', self::MARCHE_A);
        $livreurA = $this->livreurEnAttente(self::MARCHE_A);
        $livreurB = $this->livreurEnAttente(self::MARCHE_B);

        $reponse = $this->withHeaders($this->entetes($responsable))
            ->getJson('/api/auth/livreurs?statut=en_attente')
            ->assertOk();

        $ids = collect($reponse->json('livreurs'))->pluck('id')->all();

        $this->assertContains((string) $livreurA->id, $ids);
        $this->assertNotContains((string) $livreurB->id, $ids);

        $marches = collect($reponse->json('livreurs'))->pluck('utilisateur.marche_id')->unique()->values()->all();
        $this->assertSame([(string) self::MARCHE_A], $marches);
    }

    // ---------------------------------------------------------- autres rôles

    /**
     * @return array<string, array{0: string, 1: int|null}>
     */
    public static function rolesNonAutorises(): array
    {
        return [
            'marchand' => ['marchand', self::MARCHE_A],
            'client' => ['client', null],
            'livreur' => ['livreur', self::MARCHE_A],
            'fournisseur' => ['fournisseur', null],
        ];
    }

    #[DataProvider('rolesNonAutorises')]
    public function test_les_autres_roles_n_accedent_pas_a_la_validation(string $role, ?int $marcheId): void
    {
        $compte = $this->creerUtilisateur($role, $marcheId);
        $livreur = $this->livreurEnAttente(self::MARCHE_A);

        $this->withHeaders($this->entetes($compte))
            ->getJson('/api/auth/livreurs')
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');

        $this->withHeaders($this->entetes($compte))
            ->postJson("/api/auth/livreurs/{$livreur->id}/valider")
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');

        $this->withHeaders($this->entetes($compte))
            ->postJson("/api/auth/livreurs/{$livreur->id}/refuser", ['motif_refus' => 'Tentative'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');

        $this->assertSame('en_attente', $livreur->fresh()->statut_validation);
    }

    public function test_la_validation_exige_un_jeton(): void
    {
        $this->getJson('/api/auth/livreurs')->assertStatus(401)->assertJsonPath('code', 'jeton_manquant');
    }

    // ------------------------------------------------------ filtre de l'admin

    public function test_l_administrateur_filtre_les_clients_et_les_livreurs(): void
    {
        $admin = $this->creerUtilisateur('admin');
        $client = $this->creerUtilisateur('client');
        $livreur = $this->creerUtilisateur('livreur', self::MARCHE_A);

        $clients = $this->withHeaders($this->entetes($admin))
            ->getJson('/api/auth/admin/utilisateurs?role=client')
            ->assertOk()
            ->json('utilisateurs');

        $this->assertContains((string) $client->id, array_column($clients, 'id'));
        $this->assertNotContains((string) $livreur->id, array_column($clients, 'id'));
        $this->assertSame(['client'], array_values(array_unique(array_column($clients, 'role'))));

        $livreurs = $this->withHeaders($this->entetes($admin))
            ->getJson('/api/auth/admin/utilisateurs?role=livreur')
            ->assertOk()
            ->json('utilisateurs');

        $this->assertContains((string) $livreur->id, array_column($livreurs, 'id'));
        $this->assertNotContains((string) $client->id, array_column($livreurs, 'id'));
        $this->assertSame(['livreur'], array_values(array_unique(array_column($livreurs, 'role'))));
    }
}
