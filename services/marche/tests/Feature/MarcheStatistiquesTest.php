<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Loyer;
use App\Models\Marche;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class MarcheStatistiquesTest extends TestCase
{
    use DatabaseTransactions;

    private function entetesJwt(string $role, ?string $marcheId = null, string $id = '10'): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    private function marche(string $nom): Marche
    {
        return Marche::create(['nom' => $nom, 'ville' => 'Casablanca', 'statut' => 'actif']);
    }

    private function boutique(Marche $marche, string $numero, ?string $marchandId, string $loyer = '1000.00'): Boutique
    {
        return $marche->boutiques()->create([
            'numero' => $numero,
            'marchand_id' => $marchandId,
            'loyer_mensuel' => $loyer,
            'statut' => $marchandId === null ? 'libre' : 'occupee',
        ]);
    }

    private function loyer(Boutique $boutique, int $decalage, string $statut, string $montant = '1000.00'): Loyer
    {
        return Loyer::create([
            'boutique_id' => $boutique->id,
            'mois' => now()->startOfMonth()->subMonthsNoOverflow($decalage)->toDateString(),
            'montant' => $montant,
            'statut' => $statut,
            'date_paiement' => $statut === 'paye' ? now()->toDateString() : null,
        ]);
    }

    /**
     * Marché de test : 2 boutiques occupées, 1 libre.
     *   mois -4 : A paye 1000, B paye 1500
     *   mois -2 : A en_retard 1000, B paye 1500
     *   mois  0 : A a_payer 1000
     *   mois -8 : A paye (hors période de 6 mois)
     */
    private function marcheAvecLoyers(): Marche
    {
        $marche = $this->marche('Marché stats '.uniqid());
        $a = $this->boutique($marche, 'A', '880001', '1000.00');
        $b = $this->boutique($marche, 'B', '880002', '1500.00');
        $this->boutique($marche, 'C', null);

        $this->loyer($a, 4, 'paye');
        $this->loyer($b, 4, 'paye', '1500.00');
        $this->loyer($a, 2, 'en_retard');
        $this->loyer($b, 2, 'paye', '1500.00');
        $this->loyer($a, 0, 'a_payer');
        $this->loyer($a, 8, 'paye');

        return $marche;
    }

    public function test_les_statistiques_d_un_marche_correspondent_aux_loyers_et_boutiques(): void
    {
        $marche = $this->marcheAvecLoyers();

        // Un autre marché ne doit pas se mélanger aux chiffres.
        $autre = $this->marche('Autre marché '.uniqid());
        $this->loyer($this->boutique($autre, 'Z', '880003'), 2, 'paye');

        $reponse = $this->withHeaders($this->entetesJwt('admin'))
            ->getJson("/api/marche/marches/{$marche->id}/statistiques")
            ->assertOk()
            ->assertJsonStructure([
                'periode' => ['debut', 'fin'],
                'series' => ['loyers_payes', 'loyers_impayes', 'montant_loyers_payes', 'montant_loyers_impayes', 'boutiques_par_statut'],
                'totaux',
            ]);

        // Mois du plus ancien au plus récent : -5, -4, -3, -2, -1, 0.
        $this->assertSame([0, 2, 0, 1, 0, 0], array_column($reponse->json('series.loyers_payes'), 'valeur'));
        $this->assertSame([0, 0, 0, 1, 0, 1], array_column($reponse->json('series.loyers_impayes'), 'valeur'));
        $this->assertEquals([0, 2500, 0, 1500, 0, 0], array_column($reponse->json('series.montant_loyers_payes'), 'valeur'));
        $this->assertEquals([0, 0, 0, 1000, 0, 1000], array_column($reponse->json('series.montant_loyers_impayes'), 'valeur'));
        $this->assertSame(
            [['libelle' => 'occupee', 'valeur' => 2], ['libelle' => 'libre', 'valeur' => 1]],
            $reponse->json('series.boutiques_par_statut'),
        );

        $reponse->assertJsonPath('totaux.loyers_payes', 3)
            ->assertJsonPath('totaux.loyers_impayes', 2)
            ->assertJsonPath('totaux.boutiques_occupees', 2)
            ->assertJsonPath('totaux.boutiques_libres', 1);

        $this->assertEquals(4000, $reponse->json('totaux.montant_loyers_payes'));
        $this->assertEquals(2000, $reponse->json('totaux.montant_loyers_impayes'));

        $this->assertSame(now()->subMonthsNoOverflow(5)->format('Y-m'), $reponse->json('series.loyers_payes.0.libelle'));
    }

    public function test_un_marche_vide_renvoie_des_zeros_sur_toute_la_periode(): void
    {
        $marche = $this->marche('Marché vide '.uniqid());

        $reponse = $this->withHeaders($this->entetesJwt('admin'))
            ->getJson("/api/marche/marches/{$marche->id}/statistiques?mois=12")
            ->assertOk()
            ->assertJsonPath('totaux.loyers_payes', 0)
            ->assertJsonPath('totaux.boutiques_libres', 0);

        $this->assertCount(12, $reponse->json('series.loyers_payes'));
        $this->assertSame(array_fill(0, 12, 0), array_column($reponse->json('series.loyers_payes'), 'valeur'));
    }

    public function test_un_responsable_ne_voit_que_son_marche(): void
    {
        $sien = $this->marcheAvecLoyers();
        $autre = $this->marcheAvecLoyers();

        $this->withHeaders($this->entetesJwt('responsable', (string) $sien->id))
            ->getJson("/api/marche/marches/{$sien->id}/statistiques")
            ->assertOk()
            ->assertJsonPath('totaux.loyers_payes', 3);

        $this->withHeaders($this->entetesJwt('responsable', (string) $sien->id))
            ->getJson("/api/marche/marches/{$autre->id}/statistiques")
            ->assertStatus(403)
            ->assertJsonPath('code', 'acces_marche_refuse');
    }

    public function test_les_autres_roles_n_ont_pas_acces(): void
    {
        $marche = $this->marche('Marché fermé '.uniqid());

        foreach (['marchand', 'fournisseur', 'client', 'livreur'] as $role) {
            $this->withHeaders($this->entetesJwt($role, (string) $marche->id))
                ->getJson("/api/marche/marches/{$marche->id}/statistiques")
                ->assertStatus(403)
                ->assertJsonPath('code', 'role_insuffisant');
        }
    }

    public function test_le_parametre_mois_est_borne(): void
    {
        $marche = $this->marche('Marché bornes '.uniqid());

        $this->withHeaders($this->entetesJwt('admin'))
            ->getJson("/api/marche/marches/{$marche->id}/statistiques?mois=25")
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');

        $this->withHeaders($this->entetesJwt('admin'))
            ->getJson('/api/marche/marches/999999999/statistiques')
            ->assertStatus(404);
    }
}
