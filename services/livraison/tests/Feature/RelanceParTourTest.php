<?php

namespace Tests\Feature;

use App\Models\DisponibiliteLivreur;
use App\Models\Livraison;
use App\Models\OffreLivraison;
use App\Services\DispatchLivraison;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ScenarioLivraison;
use Tests\TestCase;

/**
 * Relance par tour de recherche : une relance du marchand ouvre un nouveau
 * tour ; dans un tour, un livreur reçoit au plus une offre pour la mission ;
 * d'un tour à l'autre, il peut la recevoir de nouveau.
 */
class RelanceParTourTest extends TestCase
{
    use DatabaseTransactions;
    use ScenarioLivraison;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparerScenario();
    }

    private function dispatch(): DispatchLivraison
    {
        return app(DispatchLivraison::class);
    }

    private function offreActive(Livraison $livraison): ?OffreLivraison
    {
        return OffreLivraison::query()->where('livraison_id', $livraison->id)->where('statut', 'envoyee')->first();
    }

    private function expirerMaintenant(Livraison $livraison): void
    {
        OffreLivraison::query()->where('livraison_id', $livraison->id)->where('statut', 'envoyee')
            ->update(['expire_le' => now()->subSecond()]);
        $this->dispatch()->expirerOffres();
    }

    private function relancer(Livraison $livraison, string $marchandId = '10')
    {
        return $this->withHeaders($this->entetes('marchand', $marchandId))
            ->postJson('/api/livraison/livraisons/commande/'.$livraison->commande_id.'/relancer');
    }

    /** Mission sollicitant un seul livreur ; le tour 1 se termine sans livreur. */
    private function missionSansLivreurApresExpiration(string $livreurId): Livraison
    {
        $this->livreurDisponible($livreurId, 100);
        $livraison = $this->mission(['marchand_id' => '10']);

        $premiere = $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);
        $this->assertSame($livreurId, $premiere->livreur_id);
        $this->assertSame(1, $premiere->tour);

        $this->expirerMaintenant($livraison);
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);

        return $livraison;
    }

    public function test_offre_expiree_puis_relance_le_meme_livreur_recoit_le_tour_2(): void
    {
        $livraison = $this->missionSansLivreurApresExpiration('8711');

        $this->relancer($livraison)->assertOk()->assertJsonPath('livraison.etape', 'recherche');

        $this->assertSame(2, $livraison->fresh()->tour_recherche);
        $offre = $this->offreActive($livraison);
        $this->assertNotNull($offre, 'Le même livreur est sollicité de nouveau.');
        $this->assertSame('8711', $offre->livreur_id);
        $this->assertSame(2, $offre->tour);

        // L'historique du tour 1 est conservé.
        $this->assertSame(['1:expiree', '2:envoyee'], OffreLivraison::query()->where('livraison_id', $livraison->id)
            ->orderBy('id')->get()->map(fn ($o) => $o->tour.':'.$o->statut)->all());

        // Le popup du livreur se restaure sur l'offre du tour 2, qu'il peut accepter.
        $this->withHeaders($this->entetes('livreur', '8711'))
            ->getJson('/api/livraison/livreur/offre-en-cours')
            ->assertOk()->assertJsonPath('offre.id', (string) $offre->id)->assertJsonPath('offre.tour', 2);
        $this->withHeaders($this->entetes('livreur', '8711'))
            ->postJson('/api/livraison/livreur/offres/'.$offre->id.'/accepter')
            ->assertOk()->assertJsonPath('course.livreur_id', '8711');

        // Le champ tour figure dans les événements d'offre et de relance.
        $this->assertSame([1, 2], array_column($this->evenements('livraison.offre_envoyee', $livraison), 'tour'));
        $this->assertSame([1], array_column($this->evenements('livraison.offre_expiree', $livraison), 'tour'));
        $this->assertSame([2], array_column($this->evenements('livraison.recherche_relancee', $livraison), 'tour'));
    }

    public function test_offre_refusee_puis_relance_le_meme_livreur_recoit_le_tour_2_puis_le_tour_3(): void
    {
        $this->livreurDisponible('8721', 100);
        $livraison = $this->mission(['marchand_id' => '10']);
        $premiere = $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);

        $this->withHeaders($this->entetes('livreur', '8721'))
            ->postJson('/api/livraison/livreur/offres/'.$premiere->id.'/refuser')->assertOk();
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);

        foreach ([2, 3] as $tour) {
            $this->relancer($livraison)->assertOk();
            $offre = $this->offreActive($livraison);
            $this->assertSame('8721', $offre?->livreur_id, "Tour {$tour} : le livreur qui a refusé est sollicité.");
            $this->assertSame($tour, $offre->tour);

            $this->withHeaders($this->entetes('livreur', '8721'))
                ->postJson('/api/livraison/livreur/offres/'.$offre->id.'/refuser')->assertOk();
            $this->assertNotNull($livraison->fresh()->sans_livreur_le);
        }

        $this->assertSame([1, 2, 3], OffreLivraison::query()->where('livraison_id', $livraison->id)
            ->orderBy('id')->pluck('tour')->all());
        $this->assertSame([3, 3, 3], [
            $livraison->fresh()->tour_recherche,
            count($this->evenements('livraison.offre_envoyee', $livraison)),
            OffreLivraison::query()->where('livraison_id', $livraison->id)->where('statut', 'refusee')->count(),
        ]);
    }

    public function test_dans_un_meme_tour_un_livreur_n_est_jamais_sollicite_deux_fois(): void
    {
        $this->livreurDisponible('8731', 100);
        $this->livreurDisponible('8732', 200);
        $livraison = $this->mission();

        $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);
        $this->expirerMaintenant($livraison);
        $this->expirerMaintenant($livraison);

        // Deux candidats, deux offres puis « sans livreur » : pas de deuxième tour implicite.
        $offres = OffreLivraison::query()->where('livraison_id', $livraison->id)->orderBy('id')->get();
        $this->assertSame(['8731', '8732'], $offres->pluck('livreur_id')->all());
        $this->assertSame([1, 1], $offres->pluck('tour')->all());
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);

        // Le ticker ne relance pas seul une mission « sans livreur ».
        $this->artisan('livraison:ticker', ['--une-fois' => true])->assertSuccessful();
        $this->assertSame(2, OffreLivraison::query()->where('livraison_id', $livraison->id)->count());
    }

    public function test_max_offres_compte_par_tour(): void
    {
        config(['livraison.max_offres' => 2]);
        foreach (['8741' => 100, '8742' => 200, '8743' => 300] as $id => $distance) {
            $this->livreurDisponible($id, $distance);
        }
        $livraison = $this->mission(['marchand_id' => '10']);

        $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);
        $this->expirerMaintenant($livraison);
        $this->expirerMaintenant($livraison);
        $this->assertSame('offres_epuisees', $this->evenements('livraison.sans_livreur', $livraison)[0]['raison']);

        // Tour 2 : de nouveau 2 offres, en recommençant par le plus proche.
        $this->relancer($livraison)->assertOk();
        $this->assertSame('8741', $this->offreActive($livraison)->livreur_id);
        $this->expirerMaintenant($livraison);
        $this->assertSame('8742', $this->offreActive($livraison)->livreur_id);
        $this->expirerMaintenant($livraison);

        $parTour = OffreLivraison::query()->where('livraison_id', $livraison->id)
            ->selectRaw('tour, COUNT(*) AS n')->groupBy('tour')->orderBy('tour')->pluck('n', 'tour')->all();
        $this->assertSame([1 => 2, 2 => 2], array_map('intval', $parTour));
        $sansLivreur = $this->evenements('livraison.sans_livreur', $livraison);
        $this->assertSame(['offres_epuisees', 'offres_epuisees'], array_column($sansLivreur, 'raison'));
        $this->assertSame([2, 2], array_column($sansLivreur, 'offres_envoyees'));
        $this->assertSame([1, 2], array_column($sansLivreur, 'tour'));
    }

    public function test_double_relance_un_seul_nouveau_tour_le_second_recoit_409(): void
    {
        // Cas le plus exposé : aucun livreur disponible au moment de la relance.
        $livraison = $this->missionSansLivreurApresExpiration('8751');
        DisponibiliteLivreur::query()->whereKey('8751')->update(['disponible' => false]);

        $this->relancer($livraison)->assertOk();
        // La mission n'est plus « sans livreur » : le second clic (sérialisé
        // par le verrou de ligne) est refusé au lieu d'ouvrir un tour 3.
        $this->relancer($livraison)->assertStatus(409)->assertJsonPath('code', 'relance_impossible');

        $this->assertSame(2, $livraison->fresh()->tour_recherche);
        $this->assertCount(1, $this->evenements('livraison.recherche_relancee', $livraison));

        // Le ticker constate ensuite l'absence de candidat pour le tour 2.
        $this->artisan('livraison:ticker', ['--une-fois' => true])->assertSuccessful();
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame(2, collect($this->evenements('livraison.sans_livreur', $livraison))->last()['tour']);
    }

    public function test_relance_hors_statut_sans_livreur_409(): void
    {
        $this->livreurDisponible('8761', 100);
        $livraison = $this->mission(['marchand_id' => '10']);
        $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);

        // Recherche en cours (offre en attente).
        $this->relancer($livraison)->assertStatus(409)->assertJsonPath('code', 'relance_impossible');

        // Course acceptée.
        $offre = $this->offreActive($livraison);
        $this->withHeaders($this->entetes('livreur', '8761'))
            ->postJson('/api/livraison/livreur/offres/'.$offre->id.'/accepter')->assertOk();
        $this->relancer($livraison)->assertStatus(409)->assertJsonPath('code', 'relance_impossible');

        // Seul le marchand de la commande peut relancer.
        $this->relancer($livraison, '11')->assertStatus(403)->assertJsonPath('code', 'acces_refuse');

        $this->assertSame(1, $livraison->fresh()->tour_recherche);
    }

    public function test_une_offre_d_un_ancien_tour_n_est_jamais_acceptable(): void
    {
        $this->livreurDisponible('8771', 100);
        $this->livreurDisponible('8772', 200);
        $livraison = $this->mission(['marchand_id' => '10', 'tour_recherche' => 2]);

        // Offre du tour 1 restée « envoyée » et non échue (fenêtre de course).
        $ancienne = OffreLivraison::create([
            'livraison_id' => $livraison->id, 'livreur_id' => '8772', 'tour' => 1, 'rang' => 1, 'distance_m' => 200,
            'statut' => 'envoyee', 'envoyee_le' => now(), 'expire_le' => now()->addSeconds(30),
        ]);

        // Elle ne restaure aucun popup...
        $this->withHeaders($this->entetes('livreur', '8772'))
            ->getJson('/api/livraison/livreur/offre-en-cours')->assertOk()->assertJsonPath('offre', null);

        // ... et ne peut être ni acceptée ni refusée.
        $this->withHeaders($this->entetes('livreur', '8772'))
            ->postJson('/api/livraison/livreur/offres/'.$ancienne->id.'/accepter')
            ->assertStatus(409)->assertJsonPath('code', 'offre_expiree');
        $this->withHeaders($this->entetes('livreur', '8772'))
            ->postJson('/api/livraison/livreur/offres/'.$ancienne->id.'/refuser')
            ->assertStatus(409)->assertJsonPath('code', 'offre_expiree');

        $this->assertNull($livraison->fresh()->livreur_id);
        $this->assertSame('a_affecter', $livraison->fresh()->statut);

        // Le dispatch du tour 2 ignore l'offre du tour 1 : il sollicite le plus proche.
        $offre = $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);
        $this->assertSame(['8771', 2], [$offre->livreur_id, $offre->tour]);
    }

    public function test_la_contrainte_unique_empeche_deux_offres_identiques(): void
    {
        $livraison = $this->mission();
        $offre = fn (int $tour) => OffreLivraison::create([
            'livraison_id' => $livraison->id, 'livreur_id' => '8781', 'tour' => $tour, 'rang' => $tour, 'distance_m' => 100,
            'statut' => 'expiree', 'envoyee_le' => now(), 'expire_le' => now(),
        ]);

        $offre(1);
        $offre(2); // Autre tour : autorisé.

        $this->expectException(QueryException::class);
        $offre(2); // Même livraison, même tour, même livreur : refusé par MySQL.
    }
}
