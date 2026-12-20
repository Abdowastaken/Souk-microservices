<?php

namespace Tests\Feature;

use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Les statistiques d'administration sont globales : la base de développement
 * contient déjà des comptes. Les tests comparent donc l'écart avant / après
 * l'ajout d'un jeu de données connu, dans une transaction annulée.
 */
class AdminStatistiquesTest extends TestCase
{
    use DatabaseTransactions;

    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->compte('admin');
    }

    private function compte(string $role, array $attributs = [], ?string $creeLe = null): Utilisateur
    {
        $utilisateur = new Utilisateur(array_merge([
            'nom' => 'Stat',
            'telephone' => fake()->unique()->numerify('05########'),
            'mot_de_passe' => 'MotDePasse123!',
            'role' => $role,
            'marche_id' => in_array($role, ['responsable', 'marchand', 'livreur'], true) ? 1 : null,
            'statut' => 'actif',
        ], $attributs));

        if ($creeLe !== null) {
            $utilisateur->forceFill(['created_at' => $creeLe]);
        }

        $utilisateur->save();

        return $utilisateur;
    }

    private function client(string $ville, string $naissance, bool $consentement = true, ?string $creeLe = null): Utilisateur
    {
        $client = $this->compte('client', ['ville' => $ville, 'date_naissance' => $naissance, 'sexe' => 'femme'], $creeLe);

        $client->client()->create([
            'quartier' => 'Centre',
            'mode_reception_prefere' => 'livraison',
            'canal_decouverte' => 'autre',
            'consentement_donnees' => $consentement,
            'date_consentement' => now(),
        ]);

        return $client;
    }

    private function statistiques(string $requete = ''): array
    {
        return $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->admin))
            ->getJson('/api/auth/admin/statistiques'.$requete)
            ->assertOk()
            ->json();
    }

    private static function valeurs(array $serie): array
    {
        return array_combine(array_column($serie, 'libelle'), array_column($serie, 'valeur'));
    }

    private static function mois(int $decalage): string
    {
        return now()->startOfMonth()->subMonthsNoOverflow($decalage)->addDays(9)->setTime(11, 0)->toDateTimeString();
    }

    public function test_la_reponse_suit_le_format_commun(): void
    {
        $reponse = $this->statistiques();

        $this->assertSame(['periode', 'series', 'totaux'], array_keys($reponse));
        $this->assertSame(['debut', 'fin'], array_keys($reponse['periode']));
        $this->assertSame(now()->startOfMonth()->subMonthsNoOverflow(5)->toDateString(), $reponse['periode']['debut']);
        $this->assertSame(now()->endOfMonth()->toDateString(), $reponse['periode']['fin']);

        $this->assertSame(
            ['utilisateurs_par_role', 'inscriptions_par_mois', 'validations_en_attente', 'clients_par_ville', 'clients_par_tranche_age'],
            array_keys($reponse['series']),
        );
        $this->assertSame(
            ['admin', 'responsable', 'marchand', 'fournisseur', 'client', 'livreur'],
            array_column($reponse['series']['utilisateurs_par_role'], 'libelle'),
        );
        $this->assertSame(
            ['<18', '18-25', '26-35', '36-45', '46-60', '60+'],
            array_slice(array_column($reponse['series']['clients_par_tranche_age'], 'libelle'), 0, 6),
        );

        // Mois continus, du plus ancien au plus récent.
        $libelles = array_column($reponse['series']['inscriptions_par_mois'], 'libelle');
        $this->assertCount(6, $libelles);
        foreach ($libelles as $i => $libelle) {
            $this->assertSame(now()->startOfMonth()->subMonthsNoOverflow(5 - $i)->format('Y-m'), $libelle);
        }
    }

    public function test_les_totaux_suivent_les_donnees_ajoutees(): void
    {
        $avant = $this->statistiques();

        $this->compte('marchand', [], self::mois(2));
        $this->compte('livreur', [], self::mois(2))->livreur()->create(['type_vehicule' => 'velo', 'statut_validation' => 'en_attente']);
        $this->compte('fournisseur', [], self::mois(4))->fournisseur()->create([
            'type' => 'ferme', 'ville' => 'Berkane', 'statut_validation' => 'en_attente',
        ]);
        $this->compte('fournisseur')->fournisseur()->create(['type' => 'ferme', 'ville' => 'Fès', 'statut_validation' => 'valide']);
        $this->compte('marchand', [], self::mois(9)); // hors période de 6 mois

        $ville = 'Zzville '.uniqid();
        $this->client($ville, now()->subYears(30)->toDateString());              // 26-35
        $this->client($ville, now()->subYears(70)->toDateString());              // 60+
        $this->client($ville, now()->subYears(20)->toDateString(), false);       // sans consentement : hors vue

        $apres = $this->statistiques();

        // Par rôle : état actuel, y compris le compte hors période et l'admin du setUp.
        $roleAvant = self::valeurs($avant['series']['utilisateurs_par_role']);
        $roleApres = self::valeurs($apres['series']['utilisateurs_par_role']);
        $this->assertSame($roleAvant['marchand'] + 2, $roleApres['marchand']);
        $this->assertSame($roleAvant['fournisseur'] + 2, $roleApres['fournisseur']);
        $this->assertSame($roleAvant['livreur'] + 1, $roleApres['livreur']);
        $this->assertSame($roleAvant['client'] + 3, $roleApres['client']);
        $this->assertSame($avant['totaux']['utilisateurs'] + 8, $apres['totaux']['utilisateurs']);

        // Inscriptions : 2 au mois -2, 1 au mois -4, 4 ce mois-ci (clients + fournisseur validé).
        $mAvant = array_column($avant['series']['inscriptions_par_mois'], 'valeur');
        $mApres = array_column($apres['series']['inscriptions_par_mois'], 'valeur');
        $this->assertSame([0, 1, 0, 2, 0, 4], array_map(fn ($a, $b) => $b - $a, $mAvant, $mApres));
        $this->assertSame($avant['totaux']['inscriptions'] + 7, $apres['totaux']['inscriptions']);

        $this->assertSame($avant['totaux']['fournisseurs_en_attente'] + 1, $apres['totaux']['fournisseurs_en_attente']);
        $this->assertSame($avant['totaux']['livreurs_en_attente'] + 1, $apres['totaux']['livreurs_en_attente']);
        $this->assertSame(
            ['fournisseurs' => $apres['totaux']['fournisseurs_en_attente'], 'livreurs' => $apres['totaux']['livreurs_en_attente']],
            self::valeurs($apres['series']['validations_en_attente']),
        );

        // Clients analysés (vue) : 2 seulement, le client sans consentement est exclu.
        $this->assertSame(2, self::valeurs($apres['series']['clients_par_ville'])[$ville]);
        $this->assertSame($avant['totaux']['clients_analyses'] + 2, $apres['totaux']['clients_analyses']);

        $trancheAvant = self::valeurs($avant['series']['clients_par_tranche_age']);
        $trancheApres = self::valeurs($apres['series']['clients_par_tranche_age']);
        $this->assertSame($trancheAvant['26-35'] + 1, $trancheApres['26-35']);
        $this->assertSame($trancheAvant['60+'] + 1, $trancheApres['60+']);
        $this->assertSame($trancheAvant['18-25'], $trancheApres['18-25']);
    }

    public function test_le_parametre_mois_change_la_periode(): void
    {
        $reponse = $this->statistiques('?mois=24');

        $this->assertCount(24, $reponse['series']['inscriptions_par_mois']);
        $this->assertSame(now()->startOfMonth()->subMonthsNoOverflow(23)->toDateString(), $reponse['periode']['debut']);

        foreach (['0', '25', 'abc'] as $mois) {
            $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->admin))
                ->getJson('/api/auth/admin/statistiques?mois='.$mois)
                ->assertStatus(422)
                ->assertJsonPath('code', 'validation');
        }
    }

    public function test_seul_un_administrateur_y_accede(): void
    {
        foreach (['responsable', 'marchand', 'fournisseur', 'client', 'livreur'] as $role) {
            $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->compte($role)))
                ->getJson('/api/auth/admin/statistiques')
                ->assertStatus(403)
                ->assertJsonPath('code', 'role_insuffisant');
        }
    }
}
