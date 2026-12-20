<?php

namespace Tests\Support;

use App\Models\DisponibiliteLivreur;
use App\Providers\AppServiceProvider;
use Illuminate\Cache\RateLimiter;
use App\Models\Livraison;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * Outils communs aux tests de livraison : auth-users et marche simulés
 * (Http::fake, état modifiable), jetons, missions, livreurs disponibles et
 * lecture de l'outbox. Les tests de dispatch utilisent la ville fictive
 * « Villetest » pour ne jamais croiser des livreurs réels de la base locale.
 */
trait ScenarioLivraison
{
    /** @var array<string, array<string, mixed>> Livreurs simulés (auth-users). */
    protected array $livreurs = [];

    /** @var array<string, array<string, mixed>> Marchés simulés (marche). */
    protected array $marches = [];

    /** Derb Omar (Casablanca) : point de départ des missions de test. */
    protected const DEPART = [33.5965, -7.6108];

    protected function preparerScenario(): void
    {
        config([
            'cache.default' => 'array',
            'souk.service_token' => 'jeton-test',
            'livraison.delai_offre_s' => 30,
            'livraison.delai_recherche_s' => 0,
            'livraison.max_offres' => 5,
            'livraison.position_peremption_s' => 120,
            'livraison.rayon_proche_m' => 100,
            'livraison.precision_max_m' => 80,
            'livraison.delai_attente_client_min' => 10,
        ]);

        // Le conteneur impose CACHE_STORE=file et AppServiceProvider résout le
        // limiteur au démarrage : on le recrée sur le cache array pour que les
        // compteurs ne débordent pas d'un test à l'autre.
        $this->app->forgetInstance(RateLimiter::class);
        \Illuminate\Support\Facades\RateLimiter::clearResolvedInstance(RateLimiter::class);
        (new AppServiceProvider($this->app))->boot();

        $this->marches = [
            '1' => ['id' => '1', 'nom' => 'Marché de Oujda', 'adresse' => 'Centre', 'ville' => 'Oujda', 'latitude' => 34.6814, 'longitude' => -1.9086],
            '8801' => ['id' => '8801', 'nom' => 'Marché test', 'adresse' => 'Derb Omar', 'ville' => 'Villetest', 'latitude' => self::DEPART[0], 'longitude' => self::DEPART[1]],
            '8802' => ['id' => '8802', 'nom' => 'Marché autre ville', 'adresse' => 'Ailleurs', 'ville' => 'Autreville', 'latitude' => 34.0, 'longitude' => -6.8],
        ];

        Http::fake(function (RequeteHttp $requete) {
            if (preg_match('#/interne/livreurs/(\d+)$#', $requete->url(), $m) === 1) {
                return isset($this->livreurs[$m[1]])
                    ? Http::response(['livreur' => $this->livreurs[$m[1]]])
                    : Http::response(['erreur' => 'Livreur introuvable.', 'code' => 'livreur_introuvable'], 404);
            }

            if (preg_match('#/interne/marches/(\d+)$#', $requete->url(), $m) === 1) {
                return isset($this->marches[$m[1]])
                    ? Http::response(['marche' => $this->marches[$m[1]]])
                    : Http::response(['erreur' => 'Ressource introuvable.', 'code' => 'ressource_introuvable'], 404);
            }

            return Http::response(['erreur' => 'Route non simulée : '.$requete->url()], 500);
        });
    }

    protected function entetes(string $role, string $id = '10', ?string $marcheId = null): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => $marcheId,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    protected function declarerLivreur(string $id, string $statutValidation = 'valide', string $marcheId = '8801'): void
    {
        $this->livreurs[$id] = [
            'id' => $id, 'prenom' => 'Karim'.$id, 'nom' => 'Tazi', 'telephone' => '06100'.str_pad($id, 5, '0', STR_PAD_LEFT),
            'marche_id' => $marcheId, 'statut' => 'actif', 'statut_validation' => $statutValidation, 'type_vehicule' => 'moto',
        ];
    }

    /**
     * Livreur validé, disponible, position récente à $distanceM mètres au nord du marché.
     */
    protected function livreurDisponible(string $id, int $distanceM, string $ville = 'villetest', array $attributs = []): DisponibiliteLivreur
    {
        $this->declarerLivreur($id);

        return DisponibiliteLivreur::query()->updateOrCreate(['livreur_id' => $id], array_merge([
            'disponible' => true,
            'marche_id' => '8801',
            'ville_normalisee' => $ville,
            // 1 degré de latitude ~ 111,2 km.
            'latitude' => self::DEPART[0] + $distanceM / 111195,
            'longitude' => self::DEPART[1],
            'precision_m' => 10,
            'position_maj_le' => now(),
        ], $attributs));
    }

    protected function mission(array $attributs = []): Livraison
    {
        return Livraison::create(array_merge([
            'commande_id' => (string) random_int(800000000, 899999999),
            'client_id' => '300',
            'client_nom' => 'Alaoui',
            'client_prenom' => 'Yasmine',
            'marchand_id' => '10',
            'marche_id' => '8801',
            'marche_nom' => 'Marché test',
            'marche_ville_normalisee' => 'villetest',
            'depart_latitude' => self::DEPART[0],
            'depart_longitude' => self::DEPART[1],
            'livreur_id' => null,
            'mode_livraison' => 'livraison',
            'adresse' => '12 rue de la Liberte',
            'ville' => 'Villetest',
            // ~1,5 km au sud du marché.
            'destination_latitude' => self::DEPART[0] - 0.0135,
            'destination_longitude' => self::DEPART[1],
            'telephone_client' => '0600000099',
            'note_client' => 'Sonner deux fois',
            'montant_total' => '120.50',
            'frais_livraison' => '10.00',
            'lignes_json' => [[
                'produit_id' => '3',
                'produit_nom' => 'Tomate',
                'quantite_kg' => '10.000',
                'prix_kg' => '7.50',
            ]],
            'statut' => 'a_affecter',
            'recherche_depuis_le' => now(),
        ], $attributs));
    }

    /**
     * Événements de l'outbox d'un type pour une mission (payload décodé).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function evenements(string $type, Livraison|string $livraison): array
    {
        $id = $livraison instanceof Livraison ? (string) $livraison->id : $livraison;

        return DB::table('outbox_evenements')
            ->where('type', $type)
            ->orderBy('id')
            ->get()
            ->map(fn ($ligne) => json_decode($ligne->enveloppe, true)['payload'])
            ->filter(fn (array $payload) => ($payload['livraison_id'] ?? null) === $id)
            ->values()
            ->all();
    }

    protected function assertPayloadDeBase(array $payload, Livraison $livraison): void
    {
        foreach (['commande_id', 'livraison_id', 'client_id', 'marchand_id'] as $champ) {
            $this->assertMatchesRegularExpression('/^[1-9]\d*$/', (string) ($payload[$champ] ?? ''), $champ);
        }

        $this->assertArrayHasKey('livreur_id', $payload);
        $this->assertSame((string) $livraison->commande_id, $payload['commande_id']);
        $this->assertSame((string) $livraison->client_id, $payload['client_id']);
        $this->assertSame((string) $livraison->marchand_id, $payload['marchand_id']);

        // Jamais de position du livreur dans un événement.
        $this->assertArrayNotHasKey('latitude', $payload);
        $this->assertArrayNotHasKey('livreur_latitude', $payload);
    }
}
