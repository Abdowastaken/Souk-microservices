<?php

namespace Tests\Feature;

use App\Messaging\TraitementEvenements;
use App\Models\DisponibiliteLivreur;
use App\Models\Livraison;
use App\Models\OffreLivraison;
use App\Services\DispatchLivraison;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ScenarioLivraison;
use Tests\TestCase;

/**
 * Dispatch un par un, acceptation atomique, alerte des 100 m, client
 * injoignable, annulation de commande et disponibilité du livreur.
 */
class DispatchLivraisonTest extends TestCase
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

    // ------------------------------------------------------------------
    // Ordre et exclusions
    // ------------------------------------------------------------------

    public function test_le_plus_proche_d_abord_puis_suivant_au_refus_et_a_l_expiration(): void
    {
        $this->livreurDisponible('8611', 5000);
        $this->livreurDisponible('8612', 500);
        $this->livreurDisponible('8613', 2000);
        $livraison = $this->mission();

        $premiere = $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);
        $this->assertSame('8612', $premiere->livreur_id);
        $this->assertSame(1, $premiere->rang);
        $this->assertEqualsWithDelta(500, $premiere->distance_m, 5);
        $this->assertSame(30, (int) round($premiere->envoyee_le->diffInSeconds($premiere->expire_le)));

        // Une seule offre à la fois : un second appel n'en crée pas.
        $this->assertNull($this->dispatch()->envoyerOffreSuivante((string) $livraison->id));

        // Refus : le suivant (2 km) est sollicité immédiatement.
        $this->withHeaders($this->entetes('livreur', '8612'))
            ->postJson('/api/livraison/livreur/offres/'.$premiere->id.'/refuser')
            ->assertOk();
        $this->assertSame('refusee', $premiere->fresh()->statut);
        $this->assertSame('8613', $this->offreActive($livraison)->livreur_id);

        // Expiration (ticker) : le plus loin (5 km), et le livreur expiré est prévenu.
        $this->expirerMaintenant($livraison);
        $this->assertSame('8611', $this->offreActive($livraison)->livreur_id);
        $this->assertSame(3, $this->offreActive($livraison)->rang);

        $expirees = $this->evenements('livraison.offre_expiree', $livraison);
        $this->assertCount(1, $expirees);
        $this->assertSame('8613', $expirees[0]['livreur_id']);

        $envoyees = $this->evenements('livraison.offre_envoyee', $livraison);
        $this->assertSame(['8612', '8613', '8611'], array_column($envoyees, 'livreur_id'));
        $this->assertSame(1500, (int) round($envoyees[0]['distance_marche_client_m'], -2));
        $this->assertSame('10.00', $envoyees[0]['frais_livraison']);

        // Tous ont reçu une offre : plus de candidat -> sans livreur.
        $this->expirerMaintenant($livraison);
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame('sans_livreur', $livraison->fresh()->etape());
        $this->assertCount(1, $this->evenements('livraison.sans_livreur', $livraison));
    }

    public function test_exclusions_du_dispatch(): void
    {
        $this->livreurDisponible('8621', 100, 'villetest', ['disponible' => false]);
        $this->livreurDisponible('8622', 150, 'autreville');
        $this->livreurDisponible('8623', 200, 'villetest', ['position_maj_le' => now()->subSeconds(121)]);
        $this->livreurDisponible('8624', 250);
        $this->mission(['statut' => 'en_cours', 'livreur_id' => '8624']);
        $this->livreurDisponible('8625', 300);
        $autre = $this->mission();
        OffreLivraison::create([
            'livraison_id' => $autre->id, 'livreur_id' => '8625', 'rang' => 1, 'distance_m' => 300,
            'statut' => 'envoyee', 'envoyee_le' => now(), 'expire_le' => now()->addSeconds(30),
        ]);
        $this->livreurDisponible('8626', 350);
        $this->declarerLivreur('8626', 'en_attente');

        $livraison = $this->mission();
        $this->assertNull($this->dispatch()->envoyerOffreSuivante((string) $livraison->id));

        $this->assertSame(0, OffreLivraison::query()->where('livraison_id', $livraison->id)->count());
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame('aucun_livreur_disponible', $this->evenements('livraison.sans_livreur', $livraison)[0]['raison']);

        // Le livreur dont la validation a été retirée n'est plus disponible.
        $this->assertFalse(DisponibiliteLivreur::query()->find('8626')->disponible);
    }

    public function test_plafond_max_offres_puis_relance_par_le_marchand(): void
    {
        config(['livraison.max_offres' => 2]);
        $this->livreurDisponible('8631', 100);
        $this->livreurDisponible('8632', 200);
        $this->livreurDisponible('8633', 300);
        $livraison = $this->mission(['marchand_id' => '10']);

        $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);
        $this->expirerMaintenant($livraison);
        $this->expirerMaintenant($livraison);

        $this->assertSame(2, OffreLivraison::query()->where('livraison_id', $livraison->id)->count());
        $this->assertNotNull($livraison->fresh()->sans_livreur_le);
        $this->assertSame('offres_epuisees', $this->evenements('livraison.sans_livreur', $livraison)[0]['raison']);

        $url = '/api/livraison/livraisons/commande/'.$livraison->commande_id.'/relancer';

        $this->withHeaders($this->entetes('marchand', '11'))->postJson($url)
            ->assertStatus(403)->assertJsonPath('code', 'acces_refuse');
        $this->withHeaders($this->entetes('client', '300'))->postJson($url)
            ->assertStatus(403)->assertJsonPath('code', 'role_insuffisant');

        $this->travel(1)->seconds();
        $this->withHeaders($this->entetes('marchand', '10'))->postJson($url)
            ->assertOk()
            ->assertJsonPath('livraison.etape', 'recherche');

        // Nouveau tour : tous les livreurs redeviennent sollicitables, en
        // recommençant par le plus proche (relance par tour, changeset 008).
        $this->assertSame('8631', $this->offreActive($livraison)->livreur_id);
        $this->assertSame(2, $this->offreActive($livraison)->tour);
        $this->assertCount(1, $this->evenements('livraison.recherche_relancee', $livraison));

        // Relancer une recherche active : 409.
        $this->withHeaders($this->entetes('marchand', '10'))->postJson($url)
            ->assertStatus(409)->assertJsonPath('code', 'relance_impossible');
    }

    public function test_le_ticker_dispatch_une_mission_creee_sans_offre(): void
    {
        $this->livreurDisponible('8641', 100);
        $livraison = $this->mission();

        $this->assertNull($this->offreActive($livraison));
        $this->artisan('livraison:ticker', ['--une-fois' => true])->assertSuccessful();

        $this->assertSame('8641', $this->offreActive($livraison)->livreur_id);
        $this->assertFileExists(storage_path('app/ticker.battement'));
    }

    // ------------------------------------------------------------------
    // Acceptation
    // ------------------------------------------------------------------

    public function test_acceptation_concurrente_un_seul_gagne(): void
    {
        $this->livreurDisponible('8651', 100);
        $this->livreurDisponible('8652', 200);
        $livraison = $this->mission();
        $offreA = $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);

        // Course simulée : une seconde offre encore « envoyee » sur la même
        // mission (fenêtre entre deux transactions concurrentes).
        $offreB = OffreLivraison::create([
            'livraison_id' => $livraison->id, 'livreur_id' => '8652', 'rang' => 2, 'distance_m' => 200,
            'statut' => 'envoyee', 'envoyee_le' => now(), 'expire_le' => now()->addSeconds(30),
        ]);

        $this->withHeaders($this->entetes('livreur', '8651'))
            ->postJson('/api/livraison/livreur/offres/'.$offreA->id.'/accepter')
            ->assertOk()
            ->assertJsonPath('course.livreur_id', '8651');

        $this->withHeaders($this->entetes('livreur', '8652'))
            ->postJson('/api/livraison/livreur/offres/'.$offreB->id.'/accepter')
            ->assertStatus(409)
            ->assertJsonPath('code', 'offre_expiree');

        $this->assertSame('8651', (string) $livraison->fresh()->livreur_id);
        $this->assertSame('envoyee', $offreB->fresh()->statut, 'La transaction perdante est annulée.');
        $this->assertFalse(DisponibiliteLivreur::query()->find('8651')->disponible);
        $this->assertCount(1, $this->evenements('livraison.acceptee', $livraison));
    }

    public function test_offre_expiree_ou_d_un_autre_livreur(): void
    {
        $this->livreurDisponible('8661', 100);
        $this->declarerLivreur('8662');
        $livraison = $this->mission();
        $offre = $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);

        $this->withHeaders($this->entetes('livreur', '8662'))
            ->postJson('/api/livraison/livreur/offres/'.$offre->id.'/accepter')
            ->assertNotFound()
            ->assertJsonPath('code', 'offre_introuvable');

        $offre->update(['expire_le' => now()->subSecond()]);

        $this->withHeaders($this->entetes('livreur', '8661'))
            ->postJson('/api/livraison/livreur/offres/'.$offre->id.'/accepter')
            ->assertStatus(409)
            ->assertJsonPath('code', 'offre_expiree');

        $this->assertSame('a_affecter', $livraison->fresh()->statut);
    }

    // ------------------------------------------------------------------
    // Alerte des 100 m
    // ------------------------------------------------------------------

    private function courseEnCours(string $livreurId): Livraison
    {
        $this->livreurDisponible($livreurId, 100, 'villetest', ['disponible' => false]);

        return $this->mission(['statut' => 'en_cours', 'livreur_id' => $livreurId, 'recuperee_le' => now()]);
    }

    private function positionA(string $livreurId, Livraison $livraison, int $metresAuNord, float $precision = 15)
    {
        return $this->withHeaders($this->entetes('livreur', $livreurId))->putJson('/api/livraison/livreur/position', [
            'latitude' => $livraison->destination_latitude + $metresAuNord / 111195,
            'longitude' => $livraison->destination_longitude,
            'precision_m' => $precision,
        ]);
    }

    public function test_alerte_de_proximite_une_seule_fois_a_moins_de_100_m(): void
    {
        $livraison = $this->courseEnCours('8671');

        $this->positionA('8671', $livraison, 101)->assertOk()->assertJsonPath('proche_signale', false);
        $this->assertNull($livraison->fresh()->proche_notifie_le);

        // Précision trop faible : ignorée même à 50 m.
        $this->positionA('8671', $livraison, 50, 120)->assertOk()->assertJsonPath('proche_signale', false);
        $this->assertCount(0, $this->evenements('livraison.proche', $livraison));

        $this->positionA('8671', $livraison, 99)->assertOk()
            ->assertJsonPath('proche_signale', true)
            ->assertJsonPath('etape', 'arrive');

        $this->positionA('8671', $livraison, 20)->assertOk()->assertJsonPath('proche_signale', false);

        $proches = $this->evenements('livraison.proche', $livraison);
        $this->assertCount(1, $proches);
        $this->assertPayloadDeBase($proches[0], $livraison);
        $this->assertEqualsWithDelta(99, $proches[0]['distance_m'], 1);
        $this->assertNotNull($livraison->fresh()->arrivee_le);
    }

    public function test_position_limitee_a_12_par_minute(): void
    {
        $livraison = $this->courseEnCours('8672');

        for ($i = 0; $i < 12; $i++) {
            $this->positionA('8672', $livraison, 2000)->assertOk();
        }

        $this->positionA('8672', $livraison, 2000)->assertStatus(429)->assertJsonPath('code', 'trop_de_requetes');
    }

    // ------------------------------------------------------------------
    // Client injoignable
    // ------------------------------------------------------------------

    public function test_client_injoignable_seulement_apres_le_delai_d_attente(): void
    {
        $livraison = $this->courseEnCours('8681');
        $url = '/api/livraison/livraisons/'.$livraison->id.'/annuler-client-absent';
        $livreur = $this->entetes('livreur', '8681');

        // Pas encore arrivé.
        $this->withHeaders($livreur)->postJson($url)->assertStatus(409)->assertJsonPath('code', 'delai_attente_non_ecoule');

        $this->positionA('8681', $livraison, 30)->assertJsonPath('proche_signale', true);

        $this->travel(9)->minutes();
        $this->withHeaders($livreur)->postJson($url)->assertStatus(409)->assertJsonPath('code', 'delai_attente_non_ecoule');

        $this->travel(2)->minutes();
        $this->withHeaders($livreur)->postJson($url)->assertOk()
            ->assertJsonPath('livraison.statut', 'echec')
            ->assertJsonPath('livraison.motif_echec', 'client_injoignable');

        $echecs = $this->evenements('livraison.echouee', $livraison);
        $this->assertCount(1, $echecs);
        $this->assertSame('client_injoignable', $echecs[0]['motif']);
        $this->assertTrue($echecs[0]['decision_stock_requise']);
    }

    // ------------------------------------------------------------------
    // Annulation de la commande (commande.client.annulee)
    // ------------------------------------------------------------------

    private function annulation(string $commandeId): string
    {
        return app(TraitementEvenements::class)->traiter([
            'evenement_id' => (string) Str::uuid(),
            'type' => 'commande.client.annulee',
            'payload' => [
                'commande_id' => $commandeId, 'client_id' => '300', 'marchand_id' => '10',
                'statut_precedent' => 'prete_a_livrer', 'motif' => 'Client a appelé',
            ],
        ]);
    }

    public function test_annulation_de_la_commande_libere_le_livreur_et_annule_les_offres(): void
    {
        // Mission avec une offre en attente.
        $this->livreurDisponible('8691', 100);
        $enRecherche = $this->mission();
        $offre = $this->dispatch()->envoyerOffreSuivante((string) $enRecherche->id);

        $this->assertSame('traite', $this->annulation((string) $enRecherche->commande_id));
        $this->assertSame('annulee', $enRecherche->fresh()->statut);
        $this->assertSame('annulee', $offre->fresh()->statut);
        $this->assertFalse($this->evenements('livraison.offre_annulee', $enRecherche)[0]['course_annulee']);

        // Mission acceptée (livreur en route vers le marché).
        $this->livreurDisponible('8692', 100, 'villetest', ['disponible' => false]);
        $acceptee = $this->mission(['statut' => 'acceptee', 'livreur_id' => '8692']);

        $this->assertSame('traite', $this->annulation((string) $acceptee->commande_id));
        $this->assertSame('annulee', $acceptee->fresh()->statut);
        $this->assertTrue(DisponibiliteLivreur::query()->find('8692')->disponible);
        $annulee = $this->evenements('livraison.offre_annulee', $acceptee);
        $this->assertSame('8692', $annulee[0]['livreur_id']);
        $this->assertTrue($annulee[0]['course_annulee']);

        // Déjà récupérée : ignorée.
        $enCours = $this->courseEnCours('8693');
        $this->assertSame('ignore', $this->annulation((string) $enCours->commande_id));
        $this->assertSame('en_cours', $enCours->fresh()->statut);

        // Commande sans mission : ignorée.
        $this->assertSame('ignore', $this->annulation('899999999'));
    }

    // ------------------------------------------------------------------
    // Disponibilité
    // ------------------------------------------------------------------

    public function test_disponibilite_position_obligatoire_et_course_en_cours(): void
    {
        $this->declarerLivreur('8701');
        $livreur = $this->entetes('livreur', '8701');

        $this->withHeaders($livreur)->putJson('/api/livraison/livreur/disponibilite', ['disponible' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude'], 'details');

        // Position sans disponibilité : refusée.
        $this->withHeaders($livreur)->putJson('/api/livraison/livreur/position', [
            'latitude' => 33.6, 'longitude' => -7.6, 'precision_m' => 10,
        ])->assertStatus(409)->assertJsonPath('code', 'livreur_indisponible');

        $this->withHeaders($livreur)->putJson('/api/livraison/livreur/disponibilite', [
            'disponible' => true, 'latitude' => 33.6, 'longitude' => -7.61, 'precision_m' => 12,
        ])->assertOk()->assertJsonPath('disponibilite.disponible', true)
            ->assertJsonPath('disponibilite.position_recente', true);

        $etat = DisponibiliteLivreur::query()->find('8701');
        $this->assertSame('villetest', $etat->ville_normalisee);
        $this->assertSame('8801', $etat->marche_id);

        $this->mission(['statut' => 'acceptee', 'livreur_id' => '8701']);

        $this->withHeaders($livreur)->putJson('/api/livraison/livreur/disponibilite', ['disponible' => false])
            ->assertStatus(409)->assertJsonPath('code', 'course_en_cours');

        $this->withHeaders($livreur)->getJson('/api/livraison/livreur/disponibilite')
            ->assertOk()->assertJsonPath('course_en_cours', true);
    }

    public function test_devenir_indisponible_passe_l_offre_au_suivant(): void
    {
        $this->livreurDisponible('8711', 100);
        $this->livreurDisponible('8712', 200);
        $livraison = $this->mission();
        $this->dispatch()->envoyerOffreSuivante((string) $livraison->id);

        $this->withHeaders($this->entetes('livreur', '8711'))
            ->putJson('/api/livraison/livreur/disponibilite', ['disponible' => false])
            ->assertOk()->assertJsonPath('disponibilite.disponible', false);

        $this->assertSame('8712', $this->offreActive($livraison)->livreur_id);
        $this->assertSame(1, DB::table('offres_livraison')->where('livraison_id', $livraison->id)->where('statut', 'refusee')->count());
    }
}
