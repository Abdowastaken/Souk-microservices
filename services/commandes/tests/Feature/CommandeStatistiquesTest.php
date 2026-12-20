<?php

namespace Tests\Feature;

use App\Models\Commande;
use App\Models\Reclamation;
use App\Models\Strike;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\SujetJeton;
use Tests\TestCase;

class CommandeStatistiquesTest extends TestCase
{
    use DatabaseTransactions;

    /** Identifiants fictifs, absents du jeu de démonstration. */
    private const MARCHAND = '880010';

    private const AUTRE_MARCHAND = '880011';

    private const FOURNISSEUR = '880007';

    private const AUTRE_FOURNISSEUR = '880008';

    private const MARCHE = '8801';

    private const AUTRE_MARCHE = '8802';

    private function entetes(string $role, string $id = '10', ?string $marcheId = null): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    /** auth-users simulé : tout compte fournisseur porte le profil 880007. */
    private function fauxFournisseur(): void
    {
        Http::fake([
            '*/interne/fournisseurs/par-utilisateur/*' => Http::response([
                'fournisseur' => [
                    'id' => self::FOURNISSEUR,
                    'utilisateur_id' => '20',
                    'statut_validation' => 'valide',
                ],
            ]),
        ]);
    }

    private static function moisDecale(int $decalage, int $jour = 10): string
    {
        return now()->startOfMonth()->subMonthsNoOverflow($decalage)->addDays($jour - 1)->setTime(10, 0)->toDateTimeString();
    }

    private function commande(int $decalage, string $statut, string $montant, array $attributs = []): Commande
    {
        $commande = new Commande(array_merge([
            'marchand_id' => self::MARCHAND,
            'fournisseur_id' => self::FOURNISSEUR,
            'marche_id' => self::MARCHE,
            'mode_livraison' => 'livraison',
            'statut' => $statut,
            'statut_paiement' => 'non_paye',
            'montant_total' => $montant,
        ], $attributs));

        // Le mois courant est daté du 1er pour ne jamais être dans le futur.
        $commande->forceFill(['created_at' => self::moisDecale($decalage, $decalage === 0 ? 1 : 10)])->save();

        return $commande;
    }

    private function reclamation(Commande $commande, string $statut, int $decalage): Reclamation
    {
        $reclamation = new Reclamation([
            'commande_id' => $commande->id,
            'motif' => 'poids_manquant',
            'statut' => $statut,
        ]);
        $reclamation->forceFill(['created_at' => self::moisDecale($decalage, $decalage === 0 ? 1 : 12)])->save();

        return $reclamation;
    }

    private function strike(Reclamation $reclamation, Commande $commande, string $statut = 'actif', bool $expire = false): Strike
    {
        return Strike::create([
            'fournisseur_id' => $commande->fournisseur_id,
            'marche_id' => $commande->marche_id,
            'reclamation_id' => $reclamation->id,
            'date_strike' => now()->subMonthNoOverflow()->toDateString(),
            'date_expiration' => $expire ? now()->subDay()->toDateString() : now()->addMonths(5)->toDateString(),
            'statut' => $statut,
        ]);
    }

    private static function valeurs(array $serie): array
    {
        return array_combine(array_column($serie, 'libelle'), array_column($serie, 'valeur'));
    }

    /**
     * Jeu de référence du marchand 880010 (marché 8801, fournisseur 880007) et
     * données parasites d'autres marchands, fournisseurs et marchés.
     */
    private function jeuDeDonnees(): void
    {
        $receptionnee = $this->commande(1, 'receptionnee', '100.00');
        $this->commande(3, 'en_attente', '50.00');
        $this->commande(1, 'annulee', '30.00');
        $this->commande(8, 'receptionnee', '7777.00'); // hors période

        $valide = $this->reclamation($receptionnee, 'validee', 1);
        $this->strike($valide, $receptionnee);

        $ouverte = $this->reclamation($receptionnee, 'ouverte', 0);
        $this->strike($ouverte, $receptionnee, 'annule');

        // Autre marchand, même marché, autre fournisseur.
        $autre = $this->commande(0, 'livree', '999.00', [
            'marchand_id' => self::AUTRE_MARCHAND,
            'fournisseur_id' => self::AUTRE_FOURNISSEUR,
        ]);
        $this->strike($this->reclamation($autre, 'validee', 0), $autre);

        // Autre marché, même fournisseur : strike expiré.
        $ailleurs = $this->commande(2, 'acceptee', '400.00', [
            'marchand_id' => self::AUTRE_MARCHAND,
            'marche_id' => self::AUTRE_MARCHE,
        ]);
        $this->strike($this->reclamation($ailleurs, 'validee', 2), $ailleurs, 'actif', true);
    }

    public function test_un_marchand_ne_voit_que_ses_commandes(): void
    {
        $this->jeuDeDonnees();

        $reponse = $this->withHeaders($this->entetes('marchand', self::MARCHAND, self::MARCHE))
            ->getJson('/api/commandes/statistiques')
            ->assertOk()
            ->assertJsonStructure([
                'periode' => ['debut', 'fin'],
                'series' => ['commandes_par_statut', 'montant_par_mois', 'reclamations_par_statut', 'strikes_actifs_par_fournisseur'],
                'totaux' => ['commandes', 'montant_total', 'reclamations', 'strikes_actifs'],
            ]);

        $parStatut = self::valeurs($reponse->json('series.commandes_par_statut'));
        $this->assertCount(10, $parStatut);
        $this->assertSame(1, $parStatut['receptionnee']);
        $this->assertSame(1, $parStatut['en_attente']);
        $this->assertSame(1, $parStatut['annulee']);
        $this->assertSame(0, $parStatut['livree']);
        $this->assertSame(0, $parStatut['acceptee']);

        // Mois -5 … 0 ; l'annulée (30) n'entre pas dans le montant.
        $this->assertEquals([0, 0, 50, 0, 100, 0], array_column($reponse->json('series.montant_par_mois'), 'valeur'));

        $this->assertSame(
            ['ouverte' => 1, 'contestee' => 0, 'validee' => 1, 'rejetee' => 0],
            self::valeurs($reponse->json('series.reclamations_par_statut')),
        );

        $this->assertSame(
            [['libelle' => 'Fournisseur #'.self::FOURNISSEUR, 'valeur' => 1]],
            $reponse->json('series.strikes_actifs_par_fournisseur'),
        );

        $reponse->assertJsonPath('totaux.commandes', 3)
            ->assertJsonPath('totaux.reclamations', 2)
            ->assertJsonPath('totaux.strikes_actifs', 1);
        $this->assertEquals(150, $reponse->json('totaux.montant_total'));
    }

    public function test_un_marchand_sans_commande_obtient_des_mois_a_zero(): void
    {
        $reponse = $this->withHeaders($this->entetes('marchand', '880099', self::MARCHE))
            ->getJson('/api/commandes/statistiques?mois=9')
            ->assertOk()
            ->assertJsonPath('totaux.commandes', 0)
            ->assertJsonPath('totaux.strikes_actifs', 0)
            ->assertJsonPath('series.strikes_actifs_par_fournisseur', []);

        $this->assertSame(array_fill(0, 9, 0), array_map('intval', array_column($reponse->json('series.montant_par_mois'), 'valeur')));
        $this->assertSame(now()->format('Y-m'), $reponse->json('series.montant_par_mois.8.libelle'));
    }

    public function test_un_responsable_ne_voit_que_son_marche(): void
    {
        $this->jeuDeDonnees();

        $reponse = $this->withHeaders($this->entetes('responsable', '2', self::MARCHE))
            ->getJson('/api/commandes/statistiques')
            ->assertOk()
            ->assertJsonPath('totaux.commandes', 4)       // 3 du marchand + 1 de l'autre marchand
            ->assertJsonPath('totaux.reclamations', 3)
            ->assertJsonPath('totaux.strikes_actifs', 2);

        $this->assertEquals(1149, $reponse->json('totaux.montant_total'));
        $this->assertSame(0, self::valeurs($reponse->json('series.commandes_par_statut'))['acceptee']);

        // Le marché voisin : seulement sa commande acceptée, strike expiré exclu.
        $this->withHeaders($this->entetes('responsable', '3', self::AUTRE_MARCHE))
            ->getJson('/api/commandes/statistiques')
            ->assertOk()
            ->assertJsonPath('totaux.commandes', 1)
            ->assertJsonPath('totaux.strikes_actifs', 0)
            ->assertJsonPath('series.strikes_actifs_par_fournisseur', []);
    }

    public function test_un_fournisseur_ne_voit_que_ses_commandes(): void
    {
        $this->fauxFournisseur();
        $this->jeuDeDonnees();

        $reponse = $this->withHeaders($this->entetes('fournisseur', '20'))
            ->getJson('/api/commandes/statistiques')
            ->assertOk()
            ->assertJsonPath('totaux.commandes', 4)       // 3 sur 8801 + 1 acceptée sur 8802
            ->assertJsonPath('totaux.strikes_actifs', 1);

        $this->assertSame(1, self::valeurs($reponse->json('series.commandes_par_statut'))['acceptee']);
        $this->assertSame(0, self::valeurs($reponse->json('series.commandes_par_statut'))['livree']);
        $this->assertEquals(550, $reponse->json('totaux.montant_total'));
    }

    public function test_un_administrateur_voit_tout(): void
    {
        $avant = $this->withHeaders($this->entetes('admin', '1'))
            ->getJson('/api/commandes/statistiques')
            ->assertOk()
            ->json('totaux');

        $this->jeuDeDonnees();

        $apres = $this->withHeaders($this->entetes('admin', '1'))
            ->getJson('/api/commandes/statistiques')
            ->assertOk()
            ->json('totaux');

        $this->assertSame($avant['commandes'] + 5, $apres['commandes']);
        $this->assertSame($avant['reclamations'] + 4, $apres['reclamations']);
        $this->assertSame($avant['strikes_actifs'] + 2, $apres['strikes_actifs']);
        $this->assertEqualsWithDelta($avant['montant_total'] + 1549, $apres['montant_total'], 0.001);
    }

    public function test_les_autres_roles_n_ont_pas_acces(): void
    {
        foreach (['client', 'livreur'] as $role) {
            $this->withHeaders($this->entetes($role, '30'))
                ->getJson('/api/commandes/statistiques')
                ->assertStatus(403)
                ->assertJsonPath('code', 'role_insuffisant');
        }

        $this->flushHeaders()->getJson('/api/commandes/statistiques')->assertStatus(401);
    }

    public function test_le_parametre_mois_est_borne(): void
    {
        $this->withHeaders($this->entetes('admin', '1'))
            ->getJson('/api/commandes/statistiques?mois=25')
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation');
    }
}
