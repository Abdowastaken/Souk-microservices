<?php

namespace Tests\Feature;

use App\Models\Livraison;
use App\Models\OffreLivraison;
use App\Services\DispatchLivraison;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ScenarioLivraison;
use Tests\TestCase;

/**
 * Fenêtre d'attente DELAI_RECHERCHE_S avant de déclarer une mission « sans
 * livreur » faute de candidat : la mission reste en recherche et le ticker
 * réessaie à chaque passage ; une relance repart de maintenant.
 */
class DelaiRechercheTest extends TestCase
{
    use DatabaseTransactions;
    use ScenarioLivraison;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparerScenario();
        config(['livraison.delai_recherche_s' => 180]);
        $this->freezeTime();
    }

    private function dispatch(): DispatchLivraison
    {
        return app(DispatchLivraison::class);
    }

    private function ticker(): void
    {
        $this->artisan('livraison:ticker', ['--une-fois' => true])->assertSuccessful();
    }

    private function offreActive(Livraison $livraison): ?OffreLivraison
    {
        return OffreLivraison::query()
            ->where('livraison_id', $livraison->id)
            ->where('statut', 'envoyee')
            ->first();
    }

    public function test_sans_candidat_la_mission_attend_le_delai_avant_sans_livreur(): void
    {
        $livraison = $this->mission();

        $this->assertNull($this->dispatch()->envoyerOffreSuivante((string) $livraison->id));
        $this->assertNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame('a_affecter', $livraison->fresh()->statut);
        $this->assertSame('recherche', $livraison->fresh()->etape());
        $this->assertCount(0, $this->evenements('livraison.sans_livreur', $livraison));

        // Le ticker réessaie sans marquer tant que le délai n'est pas écoulé.
        $this->ticker();
        $this->assertNull($livraison->fresh()->sans_livreur_le);

        $this->travel(179)->seconds();
        $this->ticker();
        $this->assertNull($livraison->fresh()->sans_livreur_le);
        $this->assertCount(0, $this->evenements('livraison.sans_livreur', $livraison));

        $this->travel(2)->seconds();
        $this->ticker();
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame('sans_livreur', $livraison->fresh()->etape());

        $evenements = $this->evenements('livraison.sans_livreur', $livraison);
        $this->assertCount(1, $evenements);
        $this->assertSame('aucun_livreur_disponible', $evenements[0]['raison']);
        $this->assertSame(1, $evenements[0]['tour']);
        $this->assertSame(0, $evenements[0]['offres_envoyees']);

        // Un passage supplémentaire du ticker ne republie rien.
        $this->ticker();
        $this->assertCount(1, $this->evenements('livraison.sans_livreur', $livraison));
    }

    public function test_un_livreur_qui_apparait_dans_la_fenetre_est_sollicite(): void
    {
        $livraison = $this->mission();

        $this->ticker();
        $this->assertNull($this->offreActive($livraison));
        $this->assertNull($livraison->fresh()->sans_livreur_le);

        $this->travel(60)->seconds();
        $this->livreurDisponible('8811', 100);
        $this->ticker();

        $offre = $this->offreActive($livraison);
        $this->assertNotNull($offre);
        $this->assertSame('8811', $offre->livreur_id);
        $this->assertSame(1, $offre->tour);
        $this->assertNull($livraison->fresh()->sans_livreur_le);
        $this->assertCount(0, $this->evenements('livraison.sans_livreur', $livraison));
    }

    public function test_la_relance_du_marchand_repart_le_delai(): void
    {
        $livraison = $this->mission(['marchand_id' => '10']);

        $this->travel(181)->seconds();
        $this->ticker();
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);

        $this->withHeaders($this->entetes('marchand', '10'))
            ->postJson('/api/livraison/livraisons/commande/'.$livraison->commande_id.'/relancer')
            ->assertOk()
            ->assertJsonPath('livraison.etape', 'recherche');

        $this->assertNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame(2, $livraison->fresh()->tour_recherche);

        // Le nouveau délai court à partir de la relance : pas de marquage immédiat.
        $this->ticker();
        $this->assertNull($livraison->fresh()->sans_livreur_le);

        $this->travel(179)->seconds();
        $this->ticker();
        $this->assertNull($livraison->fresh()->sans_livreur_le);

        $this->travel(2)->seconds();
        $this->ticker();
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame(2, collect($this->evenements('livraison.sans_livreur', $livraison))->last()['tour']);
    }

    public function test_les_offres_epuisees_marquent_toujours_sans_attendre_le_delai(): void
    {
        config(['livraison.max_offres' => 1]);
        $this->livreurDisponible('8821', 100);
        $livraison = $this->mission();

        $premiere = $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);
        $this->assertNotNull($premiere);

        $this->withHeaders($this->entetes('livreur', '8821'))
            ->postJson('/api/livraison/livreur/offres/'.$premiere->id.'/refuser')
            ->assertOk();

        $this->assertNotNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame('offres_epuisees', $this->evenements('livraison.sans_livreur', $livraison)[0]['raison']);
    }
}
