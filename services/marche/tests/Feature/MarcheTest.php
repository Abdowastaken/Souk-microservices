<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Loyer;
use App\Models\Marche;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class MarcheTest extends TestCase
{
    use DatabaseTransactions;

    private function entetesJwt(string $role, ?int $marcheId = null, string $id = '10'): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $marcheId === null ? null : (string) $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    private function entetesService(): array
    {
        return ['X-Service-Token' => (string) config('souk.service_token')];
    }

    private function creerMarche(string $nom = 'Marché de test'): Marche
    {
        return Marche::create([
            'nom' => $nom,
            'ville' => 'Casablanca',
            'statut' => 'actif',
        ]);
    }

    public function test_un_administrateur_cree_un_marche(): void
    {
        $this->withHeaders($this->entetesJwt('admin'))
            ->postJson('/api/marche/marches', [
                'nom' => 'Marché de Rabat',
                'ville' => 'Rabat',
                'tolerance_poids_pct' => 1.5,
            ])
            ->assertCreated()
            ->assertJsonPath('marche.nom', 'Marché de Rabat')
            ->assertJsonPath('marche.statut', 'actif');
    }

    public function test_la_liste_publique_n_expose_que_les_marches_actifs(): void
    {
        $actif = $this->creerMarche('Marché public actif');
        $inactif = Marche::create([
            'nom' => 'Marché public inactif',
            'ville' => 'Fès',
            'statut' => 'inactif',
        ]);

        $reponse = $this->getJson('/api/marche/marches/publics')->assertOk();

        $ids = collect($reponse->json('marches'))->pluck('id');

        $this->assertContains((string) $actif->id, $ids);
        $this->assertNotContains((string) $inactif->id, $ids);

        $premier = $reponse->json('marches.0');
        $this->assertSame(['id', 'nom', 'ville', 'latitude', 'longitude'], array_keys($premier));
    }

    public function test_un_responsable_modifie_les_regles_de_son_marche(): void
    {
        $marche = $this->creerMarche();

        $this->withHeaders($this->entetesJwt('responsable', (int) $marche->id))
            ->putJson("/api/marche/marches/{$marche->id}/regles", [
                'tolerance_poids_pct' => 3.25,
                'seuil_alerte_strikes' => 2,
                'seuil_suspension_strikes' => 4,
                'duree_strike_mois' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('marche.tolerance_poids_pct', '3.25')
            ->assertJsonPath('marche.seuil_suspension_strikes', 4);
    }

    public function test_un_responsable_ne_peut_pas_modifier_un_autre_marche(): void
    {
        $marche = $this->creerMarche();

        $this->withHeaders($this->entetesJwt('responsable', 999))
            ->putJson("/api/marche/marches/{$marche->id}/regles", [
                'tolerance_poids_pct' => 3.25,
                'seuil_alerte_strikes' => 2,
                'seuil_suspension_strikes' => 4,
                'duree_strike_mois' => 3,
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'acces_marche_refuse');
    }

    public function test_les_regles_sont_lisibles_avec_le_jeton_de_service(): void
    {
        $marche = $this->creerMarche();

        $this->withHeaders($this->entetesService())
            ->getJson("/api/marche/marches/{$marche->id}/regles")
            ->assertOk()
            ->assertJsonPath('marche_id', (string) $marche->id)
            ->assertJsonPath('tolerance_poids_pct', '2.00')
            ->assertJsonStructure(['tolerance_poids_pct', 'seuil_alerte_strikes', 'seuil_suspension_strikes']);
    }

    public function test_les_regles_restent_protegees_sans_jeton(): void
    {
        $marche = $this->creerMarche();

        $this->getJson("/api/marche/marches/{$marche->id}/regles")
            ->assertStatus(401);
    }

    public function test_affectation_et_liberation_d_une_boutique(): void
    {
        $marche = $this->creerMarche();

        $creation = $this->withHeaders($this->entetesJwt('responsable', (int) $marche->id))
            ->postJson("/api/marche/marches/{$marche->id}/boutiques", [
                'numero' => 'B12',
                'nom_commerce' => 'Test',
                'loyer_mensuel' => 1500,
                'marchand_id' => 42,
            ])
            ->assertCreated()
            ->assertJsonPath('boutique.statut', 'occupee')
            ->assertJsonPath('boutique.marchand_id', '42');

        $boutiqueId = $creation->json('boutique.id');

        $this->withHeaders($this->entetesJwt('responsable', (int) $marche->id))
            ->putJson("/api/marche/boutiques/{$boutiqueId}", [
                'marchand_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('boutique.statut', 'libre')
            ->assertJsonPath('boutique.marchand_id', null);
    }

    public function test_generation_idempotente_des_loyers_puis_paiement(): void
    {
        $marche = $this->creerMarche();

        $boutique = Boutique::create([
            'marche_id' => $marche->id,
            'numero' => 'C1',
            'marchand_id' => 7,
            'loyer_mensuel' => 900,
            'statut' => 'occupee',
        ]);

        $mois = now()->format('Y-m');

        $this->withHeaders($this->entetesJwt('responsable', (int) $marche->id))
            ->postJson("/api/marche/marches/{$marche->id}/loyers/generer", ['mois' => $mois])
            ->assertCreated()
            ->assertJsonPath('loyers_crees', 1);

        $this->withHeaders($this->entetesJwt('responsable', (int) $marche->id))
            ->postJson("/api/marche/marches/{$marche->id}/loyers/generer", ['mois' => $mois])
            ->assertOk()
            ->assertJsonPath('loyers_crees', 0)
            ->assertJsonPath('loyers_existants', 1);

        $loyer = Loyer::where('boutique_id', $boutique->id)->firstOrFail();

        $this->withHeaders($this->entetesJwt('responsable', (int) $marche->id))
            ->putJson("/api/marche/loyers/{$loyer->id}", ['statut' => 'paye'])
            ->assertStatus(422);

        $this->withHeaders($this->entetesJwt('responsable', (int) $marche->id))
            ->putJson("/api/marche/loyers/{$loyer->id}", [
                'statut' => 'paye',
                'date_paiement' => now()->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('loyer.statut', 'paye');

        $this->assertSame(1, Loyer::where('boutique_id', $boutique->id)->count());
    }

    public function test_un_marchand_ne_voit_que_les_loyers_de_ses_boutiques(): void
    {
        $marche = $this->creerMarche();

        $mienne = Boutique::create([
            'marche_id' => $marche->id,
            'numero' => 'D1',
            'marchand_id' => 7,
            'loyer_mensuel' => 800,
            'statut' => 'occupee',
        ]);

        $autre = Boutique::create([
            'marche_id' => $marche->id,
            'numero' => 'D2',
            'marchand_id' => 8,
            'loyer_mensuel' => 800,
            'statut' => 'occupee',
        ]);

        $mois = now()->format('Y-m').'-01';

        Loyer::create([
            'boutique_id' => $mienne->id,
            'mois' => $mois,
            'montant' => 800,
            'statut' => 'a_payer',
        ]);
        Loyer::create([
            'boutique_id' => $autre->id,
            'mois' => $mois,
            'montant' => 800,
            'statut' => 'a_payer',
        ]);

        $this->withHeaders($this->entetesJwt('marchand', (int) $marche->id, '7'))
            ->getJson('/api/marche/loyers/miens')
            ->assertOk()
            ->assertJsonCount(1, 'loyers')
            ->assertJsonPath('loyers.0.boutique_id', (string) $mienne->id)
            ->assertJsonPath('loyers.0.boutique.numero', 'D1');

        $this->withHeaders($this->entetesJwt('marchand', (int) $marche->id, '7'))
            ->getJson('/api/marche/loyers/miens?statut=paye')
            ->assertOk()
            ->assertJsonCount(0, 'loyers');
    }

    public function test_un_marchand_n_accede_pas_a_la_gestion_du_marche(): void
    {
        $marche = $this->creerMarche();

        $this->withHeaders($this->entetesJwt('marchand', (int) $marche->id))
            ->getJson("/api/marche/marches/{$marche->id}/boutiques")
            ->assertStatus(403)
            ->assertJsonPath('code', 'role_insuffisant');
    }

    public function test_l_admin_renseigne_les_coordonnees_dans_les_bornes(): void
    {
        $marche = $this->creerMarche('Marché géolocalisé');

        $this->withHeaders($this->entetesJwt('admin'))
            ->putJson("/api/marche/marches/{$marche->id}", ['latitude' => 33.5965, 'longitude' => -7.6108])
            ->assertOk()
            ->assertJsonPath('marche.latitude', 33.5965)
            ->assertJsonPath('marche.longitude', -7.6108);

        $this->withHeaders($this->entetesJwt('admin'))
            ->putJson("/api/marche/marches/{$marche->id}", ['latitude' => 91, 'longitude' => -7.6])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latitude'], 'details');

        $this->withHeaders($this->entetesJwt('admin'))
            ->putJson("/api/marche/marches/{$marche->id}", ['latitude' => 33.5, 'longitude' => -181])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['longitude'], 'details');

        // Une seule coordonnée sans l'autre est refusée.
        $this->withHeaders($this->entetesJwt('admin'))
            ->postJson('/api/marche/marches', ['nom' => 'Marché incomplet', 'ville' => 'Rabat', 'latitude' => 34.0])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['longitude'], 'details');
    }

    public function test_la_route_interne_expose_les_coordonnees_avec_le_jeton_de_service(): void
    {
        $marche = Marche::create([
            'nom' => 'Marché interne',
            'ville' => 'Fès',
            'adresse' => 'Bab Ftouh',
            'latitude' => 34.0590,
            'longitude' => -4.9730,
            'statut' => 'actif',
        ]);

        $this->getJson("/interne/marches/{$marche->id}")
            ->assertStatus(401)
            ->assertJsonPath('code', 'jeton_service_invalide');

        $this->withHeaders($this->entetesJwt('admin'))
            ->getJson("/interne/marches/{$marche->id}")
            ->assertStatus(401);

        $this->withHeaders($this->entetesService())
            ->getJson("/interne/marches/{$marche->id}")
            ->assertOk()
            ->assertJsonPath('marche.nom', 'Marché interne')
            ->assertJsonPath('marche.adresse', 'Bab Ftouh')
            ->assertJsonPath('marche.ville', 'Fès')
            ->assertJsonPath('marche.latitude', 34.059)
            ->assertJsonPath('marche.longitude', -4.973)
            ->assertJsonMissingPath('marche.responsable_id');

        $this->withHeaders($this->entetesService())
            ->getJson('/interne/marches/999999')
            ->assertNotFound();
    }
}
