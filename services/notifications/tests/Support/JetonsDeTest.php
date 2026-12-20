<?php

namespace Tests\Support;

use App\Models\Notification;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * Jetons et notifications de test. Les identifiants sont hors de la plage
 * des comptes de démonstration (99xxxx) : les tests tournent sur la base de
 * développement, dans une transaction annulée à la fin.
 */
trait JetonsDeTest
{
    protected function preparerEnvironnement(): void
    {
        // Le conteneur force CACHE_STORE=file : le throttle doit rester isolé.
        config(['cache.default' => 'array']);
    }

    /**
     * @return array<string, string>
     */
    protected function entetes(string $role, string $id): array
    {
        $jeton = JWTAuth::fromUser(new SujetJeton($id, [
            'role' => $role,
            'marche_id' => in_array($role, ['marchand', 'responsable', 'livreur'], true) ? '1' : null,
            'statut' => 'actif',
        ]));

        return ['Authorization' => 'Bearer '.$jeton];
    }

    /**
     * @param  array<string, mixed>  $attributs
     */
    protected function notification(string $destinataireId, string $role = 'client', array $attributs = []): Notification
    {
        return Notification::query()->create($attributs + [
            'destinataire_id' => $destinataireId,
            'destinataire_role' => $role,
            'type' => 'livraison.en_route',
            'titre' => 'Commande en route',
            'corps' => 'Le livreur a récupéré votre commande n° 1 et se dirige vers vous.',
            'donnees' => ['commande_id' => '1'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function enveloppe(string $type, array $payload, ?string $evenementId = null): array
    {
        return [
            'evenement_id' => $evenementId ?? (string) Str::uuid(),
            'type' => $type,
            'survenu_le' => now()->toIso8601String(),
            'correlation_id' => (string) Str::uuid(),
            'payload' => $payload,
        ];
    }

    /**
     * Payload de base des événements livraison.* (ServiceLivraisons::payload).
     *
     * @param  array<string, mixed>  $supplement
     * @return array<string, mixed>
     */
    protected function payloadLivraison(array $supplement = []): array
    {
        return $supplement + [
            'livraison_id' => '990500',
            'commande_id' => '990700',
            'client_id' => '990081',
            'marchand_id' => '990003',
            'livreur_id' => '990082',
            'marche_id' => '1',
            'etape' => 'vers_marche',
        ];
    }
}
