<?php

namespace Tests\Feature;

use App\Events\FournisseurReactive;
use App\Events\FournisseurSuspendu;
use App\Messaging\Enveloppe;
use App\Models\Fournisseur;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use DatabaseTransactions;

    private function creerUtilisateur(string $telephone, string $role, ?int $marcheId = null): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Test',
            'telephone' => $telephone,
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

    private function fournisseurEnAttente(): Fournisseur
    {
        $compte = $this->creerUtilisateur(fake()->unique()->numerify('06########'), 'fournisseur');

        return $compte->fournisseur()->create([
            'type' => 'cooperative',
            'ville' => 'Agadir',
            'statut_validation' => 'en_attente',
        ]);
    }

    public function test_un_administrateur_liste_et_valide_les_fournisseurs_en_attente(): void
    {
        $admin = $this->creerUtilisateur(fake()->unique()->numerify('06########'), 'admin');
        $fournisseur = $this->fournisseurEnAttente();

        $this->withHeaders($this->entetes($admin))
            ->getJson('/api/auth/admin/fournisseurs?statut=en_attente')
            ->assertOk()
            ->assertJsonFragment(['id' => (string) $fournisseur->id]);

        $this->withHeaders($this->entetes($admin))
            ->postJson("/api/auth/admin/fournisseurs/{$fournisseur->id}/valider")
            ->assertOk()
            ->assertJsonPath('fournisseur.statut_validation', 'valide')
            ->assertJsonPath('fournisseur.valide_par', (string) $admin->id);
    }

    public function test_un_refus_exige_un_motif(): void
    {
        $admin = $this->creerUtilisateur(fake()->unique()->numerify('06########'), 'admin');
        $fournisseur = $this->fournisseurEnAttente();

        $this->withHeaders($this->entetes($admin))
            ->postJson("/api/auth/admin/fournisseurs/{$fournisseur->id}/refuser", [])
            ->assertStatus(422);

        $this->withHeaders($this->entetes($admin))
            ->postJson("/api/auth/admin/fournisseurs/{$fournisseur->id}/refuser", [
                'motif_refus' => 'Documents incomplets',
            ])
            ->assertOk()
            ->assertJsonPath('fournisseur.statut_validation', 'refuse')
            ->assertJsonPath('fournisseur.motif_refus', 'Documents incomplets');
    }

    public function test_creation_d_un_responsable_avec_marche(): void
    {
        $admin = $this->creerUtilisateur(fake()->unique()->numerify('06########'), 'admin');
        $telephone = fake()->unique()->numerify('06########');

        $this->withHeaders($this->entetes($admin))
            ->postJson('/api/auth/admin/responsables', [
                'nom' => 'Nouveau',
                'prenom' => 'Responsable',
                'telephone' => $telephone,
                'mot_de_passe' => 'MotDePasse123!',
                'mot_de_passe_confirmation' => 'MotDePasse123!',
            ])
            ->assertStatus(422);

        $this->withHeaders($this->entetes($admin))
            ->postJson('/api/auth/admin/responsables', [
                'nom' => 'Nouveau',
                'prenom' => 'Responsable',
                'telephone' => $telephone,
                'mot_de_passe' => 'MotDePasse123!',
                'mot_de_passe_confirmation' => 'MotDePasse123!',
                'marche_id' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('utilisateur.role', 'responsable')
            ->assertJsonPath('utilisateur.marche_id', '1');
    }

    public function test_suspension_d_un_fournisseur_publie_l_evenement_global(): void
    {
        Event::fake([FournisseurSuspendu::class, FournisseurReactive::class]);

        $admin = $this->creerUtilisateur(fake()->unique()->numerify('06########'), 'admin');
        $fournisseur = $this->fournisseurEnAttente();

        $this->withHeaders($this->entetes($admin))
            ->postJson("/api/auth/admin/utilisateurs/{$fournisseur->utilisateur_id}/suspendre")
            ->assertOk()
            ->assertJsonPath('utilisateur.statut', 'suspendu')
            ->assertJsonPath('evenement_publie', true);

        Event::assertDispatched(FournisseurSuspendu::class, function (FournisseurSuspendu $evenement) use ($fournisseur) {
            $payload = $evenement->payload();

            return $payload['fournisseur_id'] === (string) $fournisseur->id
                && $payload['marche_id'] === null
                && $evenement->type() === 'fournisseur.suspendu';
        });

        $this->withHeaders($this->entetes($admin))
            ->postJson("/api/auth/admin/utilisateurs/{$fournisseur->utilisateur_id}/reactiver")
            ->assertOk()
            ->assertJsonPath('utilisateur.statut', 'actif');

        Event::assertDispatched(FournisseurReactive::class, function (FournisseurReactive $evenement) use ($fournisseur) {
            $payload = $evenement->payload();

            return $payload['fournisseur_id'] === (string) $fournisseur->id
                && $payload['marche_id'] === null;
        });
    }

    public function test_un_non_administrateur_ne_peut_pas_suspendre(): void
    {
        $marchand = $this->creerUtilisateur(fake()->unique()->numerify('06########'), 'marchand', 1);
        $cible = $this->creerUtilisateur(fake()->unique()->numerify('06########'), 'fournisseur');

        $this->withHeaders($this->entetes($marchand))
            ->postJson("/api/auth/admin/utilisateurs/{$cible->id}/suspendre")
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');
    }

    /**
     * La dÃ©couverte automatique des listeners (app/Listeners) et
     * l'enregistrement explicite dans AppServiceProvider ne doivent pas se
     * cumuler : un Ã©vÃ©nement = un message publiÃ©.
     */
    public function test_un_seul_ecouteur_est_enregistre_par_evenement(): void
    {
        $ecouteurs = app('events')->getRawListeners();

        $this->assertCount(1, $ecouteurs[FournisseurSuspendu::class] ?? []);
        $this->assertCount(1, $ecouteurs[FournisseurReactive::class] ?? []);
    }

    public function test_l_evenement_porte_un_identifiant_stable(): void
    {
        $evenement = new FournisseurSuspendu('1', '5');

        $enveloppe = Enveloppe::construire($evenement);

        $this->assertSame($evenement->evenementId(), $enveloppe['evenement_id']);
        $this->assertSame($evenement->correlationId(), $enveloppe['correlation_id']);
        $this->assertSame('fournisseur.suspendu', $enveloppe['type']);
    }
}
