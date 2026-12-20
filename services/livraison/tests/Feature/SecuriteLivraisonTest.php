<?php

namespace Tests\Feature;

use App\Services\ClientsInternes;
use App\Services\DispatchLivraison;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ScenarioLivraison;
use Tests\TestCase;

/**
 * Contrôles d'accès : livreur non validé, données du client avant
 * acceptation, marchand tiers, file d'attente réservée à l'admin.
 */
class SecuriteLivraisonTest extends TestCase
{
    use DatabaseTransactions;
    use ScenarioLivraison;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparerScenario();
    }

    public function test_un_livreur_non_valide_est_refuse_partout(): void
    {
        $livraison = $this->mission(['statut' => 'en_cours', 'livreur_id' => '8801']);

        foreach (['en_attente', 'refuse'] as $statut) {
            $this->declarerLivreur('8801', $statut);
            app(ClientsInternes::class)->oublierLivreur('8801');
            $entetes = $this->entetes('livreur', '8801');

            $appels = [
                ['GET', '/api/livraison/livreur/disponibilite'],
                ['PUT', '/api/livraison/livreur/disponibilite'],
                ['PUT', '/api/livraison/livreur/position'],
                ['GET', '/api/livraison/livreur/offre-en-cours'],
                ['POST', '/api/livraison/livreur/offres/1/accepter'],
                ['GET', '/api/livraison/livreur/course-en-cours'],
                ['GET', '/api/livraison/livraisons'],
                ['GET', '/api/livraison/livraisons/'.$livraison->id],
                ['POST', '/api/livraison/livraisons/'.$livraison->id.'/livrer'],
                ['POST', '/api/livraison/livraisons/'.$livraison->id.'/annuler-client-absent'],
            ];

            foreach ($appels as [$methode, $url]) {
                $this->withHeaders($entetes)->json($methode, $url, [])
                    ->assertStatus(403)
                    ->assertJsonPath('code', 'livreur_non_valide')
                    ->assertJsonPath('statut_validation', $statut);
            }
        }

        // Compte inconnu d'auth-users : refusé aussi.
        $this->withHeaders($this->entetes('livreur', '8899'))->getJson('/api/livraison/livreur/offre-en-cours')
            ->assertStatus(403)->assertJsonPath('code', 'livreur_non_valide');

        $this->assertSame('en_cours', $livraison->fresh()->statut);
    }

    public function test_le_livreur_ne_voit_le_client_qu_apres_acceptation(): void
    {
        $this->livreurDisponible('8811', 100);
        $livraison = $this->mission();
        $offre = app(DispatchLivraison::class)->envoyerOffreSuivante((string) $livraison->id);
        $livreur = $this->entetes('livreur', '8811');

        $reponse = $this->withHeaders($livreur)->getJson('/api/livraison/livreur/offre-en-cours')->assertOk()
            ->assertJsonPath('offre.id', (string) $offre->id)
            ->assertJsonPath('offre.marche_nom', 'Marché test')
            ->assertJsonPath('offre.frais_livraison', '10.00')
            ->assertJsonPath('offre.delai_s', 30);
        $this->assertNotNull($reponse->json('offre.expire_le'));
        $this->assertNotNull($reponse->json('maintenant'));

        foreach (['Alaoui', 'Yasmine', '0600000099', '12 rue de la Liberte', 'Sonner deux fois', 'destination_latitude'] as $secret) {
            $this->assertStringNotContainsString($secret, $reponse->getContent(), $secret);
        }

        // Pas encore assigné : la mission n'est pas lisible.
        $this->withHeaders($livreur)->getJson('/api/livraison/livraisons/'.$livraison->id)
            ->assertStatus(403)->assertJsonPath('code', 'acces_refuse');
        $this->withHeaders($livreur)->getJson('/api/livraison/livraisons/commande/'.$livraison->commande_id)
            ->assertStatus(403);

        $this->withHeaders($livreur)->postJson('/api/livraison/livreur/offres/'.$offre->id.'/accepter')->assertOk();

        $this->withHeaders($livreur)->getJson('/api/livraison/livreur/course-en-cours')->assertOk()
            ->assertJsonPath('course.client_nom', 'Alaoui')
            ->assertJsonPath('course.telephone_client', '0600000099')
            ->assertJsonPath('course.adresse', '12 rue de la Liberte')
            ->assertJsonPath('course.note_client', 'Sonner deux fois')
            ->assertJsonPath('course.etape', 'vers_marche')
            ->assertJsonPath('delai_attente_client_min', 10);
    }

    public function test_marchand_proprietaire_voit_le_livreur_et_marchand_tiers_refuse(): void
    {
        $this->livreurDisponible('8821', 100);
        $livraison = $this->mission(['marchand_id' => '10']);
        $offre = app(DispatchLivraison::class)->envoyerOffreSuivante((string) $livraison->id);

        $this->withHeaders($this->entetes('marchand', '10'))
            ->getJson('/api/livraison/livraisons/commande/'.$livraison->commande_id)->assertOk()
            ->assertJsonPath('livraison.livreur', null)
            ->assertJsonPath('livraison.etape', 'recherche');

        $this->withHeaders($this->entetes('livreur', '8821'))
            ->postJson('/api/livraison/livreur/offres/'.$offre->id.'/accepter')->assertOk();

        $this->withHeaders($this->entetes('marchand', '10'))
            ->getJson('/api/livraison/livraisons/commande/'.$livraison->commande_id)->assertOk()
            ->assertJsonPath('livraison.livreur.prenom', 'Karim8821')
            ->assertJsonPath('livraison.livreur.telephone', '0610008821');

        $this->withHeaders($this->entetes('marchand', '99'))
            ->getJson('/api/livraison/livraisons/commande/'.$livraison->commande_id)
            ->assertStatus(403)->assertJsonPath('code', 'acces_refuse');

        // Le client suit les étapes sans voir le contact ni la position du livreur.
        $client = $this->withHeaders($this->entetes('client', '300'))
            ->getJson('/api/livraison/livraisons/commande/'.$livraison->commande_id)->assertOk()
            ->assertJsonPath('livraison.etape', 'vers_marche')
            ->assertJsonPath('livraison.livreur', null);
        $this->assertStringNotContainsString('0610008821', $client->getContent());
    }

    public function test_la_file_d_attente_est_reservee_a_l_admin(): void
    {
        $livraison = $this->mission();
        $this->declarerLivreur('8831');

        $this->withHeaders($this->entetes('livreur', '8831'))->getJson('/api/livraison/livraisons/disponibles')
            ->assertStatus(403)->assertJsonPath('code', 'role_insuffisant');
        $this->withHeaders($this->entetes('marchand', '10'))->getJson('/api/livraison/livraisons/disponibles')
            ->assertStatus(403);

        $ids = collect($this->withHeaders($this->entetes('admin', '1'))
            ->getJson('/api/livraison/livraisons/disponibles?marche_id=8801')->assertOk()->json('livraisons'))->pluck('id');
        $this->assertContains((string) $livraison->id, $ids->all());
    }
}
