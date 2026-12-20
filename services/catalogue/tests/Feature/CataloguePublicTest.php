<?php

namespace Tests\Feature;

use App\Models\FournisseurBloque;
use App\Models\Offre;
use App\Models\Produit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class CataloguePublicTest extends TestCase
{
    use DatabaseTransactions;

    /** Fournisseurs fictifs, absents du jeu de démonstration. */
    private const FOURNISSEUR_A = '770001';

    private const FOURNISSEUR_B = '770002';

    private const FOURNISSEUR_BLOQUE_GLOBAL = '770003';

    private const FOURNISSEUR_BLOQUE_MARCHE = '770004';

    /** Clés qui ne doivent jamais apparaître dans une réponse publique. */
    private const CLES_INTERDITES = [
        'fournisseur_id', 'fournisseur', 'fournisseurs_bloques', 'utilisateur_id', 'marchand_id',
        'telephone', 'email', 'cin', 'cin_hash', 'adresse',
    ];

    private string $jeton;

    protected function setUp(): void
    {
        parent::setUp();

        // Compose impose CACHE_STORE=file au conteneur (phpunit.xml ne l'écrase
        // pas) : sans cache mémoire, le compteur du throttle survivrait d'un
        // test et d'une exécution à l'autre.
        config(['cache.default' => 'array']);

        // Jeton propre au test : les recherches q= n'atteignent que ses produits.
        $this->jeton = 'Zzpub'.Str::lower(Str::random(8));
    }

    private function produit(string $suffixe, string $categorie = 'legume', bool $actif = true): Produit
    {
        return Produit::create([
            'nom' => $this->jeton.' '.$suffixe,
            'categorie' => $categorie,
            'actif' => $actif,
        ]);
    }

    private function offre(Produit $produit, string $prix, array $attributs = []): Offre
    {
        return Offre::create(array_merge([
            'fournisseur_id' => self::FOURNISSEUR_A,
            'produit_id' => $produit->id,
            'quantite_disponible_kg' => '100.000',
            'quantite_min_kg' => '5.000',
            'prix_kg' => $prix,
            'qualite' => 'premiere',
            'date_publication' => now(),
            'date_disponibilite' => now()->addDays(2)->toDateString(),
            'statut' => 'active',
        ], $attributs));
    }

    /**
     * Produit avec 3 offres visibles (6, 8, 10 MAD/kg) et 5 offres qui ne
     * doivent jamais compter : épuisée, masquée, retirée, quantité nulle,
     * fournisseurs bloqués (global et sur un marché).
     */
    private function produitAvecOffresMelangees(): array
    {
        FournisseurBloque::create(['fournisseur_id' => self::FOURNISSEUR_BLOQUE_GLOBAL, 'marche_id' => null]);
        FournisseurBloque::create(['fournisseur_id' => self::FOURNISSEUR_BLOQUE_MARCHE, 'marche_id' => 9001]);

        $produit = $this->produit('Tomate');

        $visibles = [
            $this->offre($produit, '10.00', ['fournisseur_id' => self::FOURNISSEUR_B]),
            $this->offre($produit, '6.00', ['qualite' => 'extra']),
            $this->offre($produit, '8.00'),
        ];

        $this->offre($produit, '1.00', ['statut' => 'epuisee', 'quantite_disponible_kg' => '0.000']);
        $this->offre($produit, '1.50', ['statut' => 'masquee']);
        $this->offre($produit, '1.75', ['statut' => 'retiree']);
        $this->offre($produit, '2.00', ['quantite_disponible_kg' => '0.000']);
        $this->offre($produit, '3.00', ['fournisseur_id' => self::FOURNISSEUR_BLOQUE_GLOBAL]);
        $this->offre($produit, '4.00', ['fournisseur_id' => self::FOURNISSEUR_BLOQUE_MARCHE]);

        return [$produit, $visibles];
    }

    /**
     * @return array<int, string>
     */
    private static function clesRecursives(mixed $valeur): array
    {
        if (! is_array($valeur)) {
            return [];
        }

        $cles = [];

        foreach ($valeur as $cle => $enfant) {
            if (is_string($cle)) {
                $cles[] = $cle;
            }

            array_push($cles, ...self::clesRecursives($enfant));
        }

        return $cles;
    }

    public function test_le_catalogue_est_accessible_sans_jeton_avec_les_agregats_des_offres_visibles(): void
    {
        [$produit] = $this->produitAvecOffresMelangees();

        $reponse = $this->getJson('/api/catalogue/public/produits?q='.$this->jeton)
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('produits.0.id', (string) $produit->id)
            ->assertJsonPath('produits.0.categorie', 'legume')
            ->assertJsonPath('produits.0.nombre_offres', 3)
            ->assertJsonPath('produits.0.prix_kg.min', '6.00')
            ->assertJsonPath('produits.0.prix_kg.moyen', '8.00')
            ->assertJsonPath('produits.0.prix_kg.max', '10.00');

        $this->assertArrayNotHasKey('offres', $reponse->json('produits.0'));
    }

    public function test_un_produit_sans_offre_visible_est_liste_avec_zero_offre(): void
    {
        $produit = $this->produit('Navet', 'autre');
        $this->offre($produit, '5.00', ['statut' => 'masquee']);

        $this->getJson('/api/catalogue/public/produits?q='.$this->jeton)
            ->assertOk()
            ->assertJsonPath('produits.0.nombre_offres', 0)
            ->assertJsonPath('produits.0.prix_kg.min', null)
            ->assertJsonPath('produits.0.prix_kg.moyen', null)
            ->assertJsonPath('produits.0.prix_kg.max', null);
    }

    public function test_un_produit_inactif_n_est_pas_liste(): void
    {
        $inactif = $this->produit('Inactif', 'legume', false);
        $this->offre($inactif, '5.00');
        $actif = $this->produit('Actif');

        $ids = array_column($this->getJson('/api/catalogue/public/produits?q='.$this->jeton)
            ->assertOk()
            ->json('produits'), 'id');

        $this->assertSame([(string) $actif->id], $ids);

        $this->getJson("/api/catalogue/public/produits/{$inactif->id}")
            ->assertStatus(404)
            ->assertJsonPath('code', 'ressource_introuvable');
    }

    public function test_le_detail_liste_les_offres_visibles_triees_par_prix(): void
    {
        [$produit, $visibles] = $this->produitAvecOffresMelangees();

        $reponse = $this->getJson("/api/catalogue/public/produits/{$produit->id}")
            ->assertOk()
            ->assertJsonPath('produit.nombre_offres', 3)
            ->assertJsonPath('produit.prix_kg.min', '6.00')
            ->assertJsonPath('produit.prix_kg.moyen', '8.00')
            ->assertJsonPath('produit.prix_kg.max', '10.00')
            ->assertJsonPath('produit.offres.0.prix_kg', '6.00')
            ->assertJsonPath('produit.offres.0.qualite', 'extra')
            ->assertJsonPath('produit.offres.0.quantite_disponible_kg', '100.000')
            ->assertJsonPath('produit.offres.0.date_disponibilite', now()->addDays(2)->toDateString());

        $this->assertSame(['6.00', '8.00', '10.00'], array_column($reponse->json('produit.offres'), 'prix_kg'));

        $attendus = collect($visibles)->sortBy(fn (Offre $o) => (float) $o->prix_kg)->map(fn (Offre $o) => (string) $o->id)->values()->all();
        $this->assertSame($attendus, array_column($reponse->json('produit.offres'), 'id'));
    }

    public function test_aucune_donnee_identifiante_n_est_exposee(): void
    {
        [$produit] = $this->produitAvecOffresMelangees();

        $liste = $this->getJson('/api/catalogue/public/produits?q='.$this->jeton)->assertOk()->json();
        $detail = $this->getJson("/api/catalogue/public/produits/{$produit->id}")->assertOk()->json();

        foreach ([$liste, $detail] as $reponse) {
            $this->assertSame([], array_values(array_intersect(self::CLES_INTERDITES, self::clesRecursives($reponse))));
        }

        $this->assertSame(
            ['id', 'qualite', 'prix_kg', 'quantite_disponible_kg', 'quantite_min_kg', 'date_disponibilite'],
            array_keys($detail['produit']['offres'][0]),
        );
    }

    public function test_un_fournisseur_bloque_est_exclu_du_listing_et_du_detail(): void
    {
        $produit = $this->produit('Bloque');
        $this->offre($produit, '5.00', ['fournisseur_id' => self::FOURNISSEUR_BLOQUE_MARCHE]);

        $this->getJson('/api/catalogue/public/produits?q='.$this->jeton)
            ->assertOk()
            ->assertJsonPath('produits.0.nombre_offres', 1);

        // Blocage sur un seul marché : un visiteur n'a pas de marché, l'offre disparaît.
        FournisseurBloque::create(['fournisseur_id' => self::FOURNISSEUR_BLOQUE_MARCHE, 'marche_id' => 9002]);

        $this->getJson('/api/catalogue/public/produits?q='.$this->jeton)
            ->assertOk()
            ->assertJsonPath('produits.0.nombre_offres', 0);

        $this->getJson("/api/catalogue/public/produits/{$produit->id}")
            ->assertOk()
            ->assertJsonPath('produit.nombre_offres', 0)
            ->assertJsonPath('produit.offres', []);
    }

    public function test_filtre_par_categorie(): void
    {
        $legume = $this->produit('Courgette', 'legume');
        $fruit = $this->produit('Figue', 'fruit');

        $ids = array_column($this->getJson('/api/catalogue/public/produits?categorie=fruit&q='.$this->jeton)
            ->assertOk()
            ->json('produits'), 'id');

        $this->assertSame([(string) $fruit->id], $ids);
        $this->assertNotContains((string) $legume->id, $ids);
    }

    public function test_recherche_sur_le_nom_sans_joker_sql(): void
    {
        $this->produit('Pomme verte');
        $this->produit('Poire');

        $this->getJson('/api/catalogue/public/produits?q='.urlencode($this->jeton.' Pomme'))
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('produits.0.nom', $this->jeton.' Pomme verte');

        // % et _ sont cherchés littéralement.
        $this->getJson('/api/catalogue/public/produits?q='.urlencode($this->jeton.'%'))
            ->assertOk()
            ->assertJsonPath('pagination.total', 0);
    }

    public function test_tri_par_prix_puis_par_nom(): void
    {
        $cher = $this->produit('A cher');
        $this->offre($cher, '9.00');
        $sansOffre = $this->produit('B sans offre');
        $economique = $this->produit('C economique');
        $this->offre($economique, '3.00');

        $parPrix = array_column($this->getJson('/api/catalogue/public/produits?tri=prix&q='.$this->jeton)
            ->assertOk()
            ->json('produits'), 'id');

        $this->assertSame([(string) $economique->id, (string) $cher->id, (string) $sansOffre->id], $parPrix);

        $parNom = array_column($this->getJson('/api/catalogue/public/produits?tri=nom&q='.$this->jeton)
            ->assertOk()
            ->json('produits'), 'id');

        $this->assertSame([(string) $cher->id, (string) $sansOffre->id, (string) $economique->id], $parNom);
    }

    public function test_pagination(): void
    {
        $this->produit('A');
        $this->produit('B');
        $this->produit('C');

        $this->getJson('/api/catalogue/public/produits?per_page=2&q='.$this->jeton)
            ->assertOk()
            ->assertJsonCount(2, 'produits')
            ->assertJsonPath('produits.0.nom', $this->jeton.' A')
            ->assertJsonPath('pagination.page', 1)
            ->assertJsonPath('pagination.par_page', 2)
            ->assertJsonPath('pagination.total', 3)
            ->assertJsonPath('pagination.derniere_page', 2);

        $this->getJson('/api/catalogue/public/produits?per_page=2&page=2&q='.$this->jeton)
            ->assertOk()
            ->assertJsonCount(1, 'produits')
            ->assertJsonPath('produits.0.nom', $this->jeton.' C')
            ->assertJsonPath('pagination.page', 2);
    }

    public function test_les_parametres_invalides_sont_refuses(): void
    {
        foreach (['per_page=51', 'per_page=0', 'tri=date', 'categorie=viande', 'page=0'] as $parametre) {
            $this->getJson('/api/catalogue/public/produits?'.$parametre)
                ->assertStatus(422)
                ->assertJsonPath('code', 'validation');
        }

        $this->getJson('/api/catalogue/public/produits?per_page=50')->assertOk();
    }

    public function test_un_produit_inexistant_repond_404(): void
    {
        $this->getJson('/api/catalogue/public/produits/999999999')
            ->assertStatus(404)
            ->assertJsonPath('code', 'ressource_introuvable');
    }

    public function test_un_jeton_quelconque_est_ignore(): void
    {
        $this->withHeader('Authorization', 'Bearer jeton-invalide')
            ->getJson('/api/catalogue/public/produits?q='.$this->jeton)
            ->assertOk();
    }

    public function test_le_catalogue_public_est_limite_a_60_requetes_par_minute(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->getJson('/api/catalogue/public/produits?per_page=1')->assertOk();
        }

        $this->getJson('/api/catalogue/public/produits?per_page=1')
            ->assertStatus(429)
            ->assertJsonPath('code', 'trop_de_requetes')
            ->assertHeader('Retry-After');

        // La limite est commune au listing et au détail.
        $this->getJson('/api/catalogue/public/produits/1')->assertStatus(429);
    }
}
