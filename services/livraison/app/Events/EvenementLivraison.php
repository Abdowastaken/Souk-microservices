<?php

namespace App\Events;

use Illuminate\Support\Str;

/**
 * Événement métier du microservice livraison, écrit dans l'outbox puis publié
 * sur RabbitMQ (souk.events). Contrat : docs/EVENEMENTS-COMMANDES-LIVRAISON.md.
 *
 * Tout payload porte commande_id, livraison_id, client_id, marchand_id et
 * livreur_id (null tant qu'aucun livreur n'est engagé), plus l'étape courante.
 * Jamais la position GPS du livreur.
 */
class EvenementLivraison implements EvenementDomaine
{
    public const TYPES = [
        'livraison.offre_envoyee',      // -> notifications (livreur sollicité)
        'livraison.offre_expiree',      // -> notifications (livreur)
        'livraison.offre_annulee',      // -> notifications (livreur : offre ou course annulée)
        'livraison.acceptee',           // -> commandes (vers_marche), notifications
        'livraison.demarree',           // -> commandes (en_livraison, vers_client), notifications
        'livraison.proche',             // -> commandes (arrive), notifications (alerte client)
        'livraison.livree',             // -> commandes (livree), notifications
        'livraison.echouee',            // -> commandes (decision de stock), notifications
        'livraison.sans_livreur',       // -> commandes (sans_livreur), notifications (marchand)
        'livraison.recherche_relancee', // -> commandes (recherche)
    ];

    public readonly string $correlationId;

    public readonly string $evenementId;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly string $type,
        private readonly array $payload,
        ?string $correlationId = null,
        ?string $evenementId = null,
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Type d’événement de livraison inconnu : '.$type);
        }

        $this->correlationId = $correlationId ?? (string) Str::uuid();
        $this->evenementId = $evenementId ?? (string) Str::uuid();
    }

    public function evenementId(): string
    {
        return $this->evenementId;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function correlationId(): string
    {
        return $this->correlationId;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
