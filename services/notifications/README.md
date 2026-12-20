# Service `notifications`

Microservice Laravel 12 (PHP 8.3) des notifications de SOUK : notifications
persistantes et diffusion temps réel sur des canaux privés (Laravel Reverb,
protocole Pusher). Base dédiée : `notifications_db` (schéma Liquibase
`database/liquibase/master-notifications_db.xml`).

## Conteneurs (même image)

| Conteneur | Commande | Rôle |
|---|---|---|
| `notifications` | `php artisan serve` | API REST `/api/notifications/*` et signature des abonnements |
| `notifications-reverb` | `php artisan reverb:start` | serveur WebSocket (0.0.0.0:8080), exposé par la gateway sous `/ws/` |
| `notifications-consumer` | `php artisan rabbitmq:consommer` | consomme `livraison.*` et `commande.*`, persiste puis diffuse |

## Domaine

- `notifications` : destinataire (`destinataire_id`, `destinataire_role`), `type`,
  `titre`, `corps` (rédigés en français côté serveur), `donnees` (JSON),
  `evenement_id`, `lue_le`, `created_at`. UNIQUE (`evenement_id`, `destinataire_id`).
- `evenements_traites` : idempotence du consommateur.

Les textes sont écrits dans `app/Services/RedactionNotifications.php`, et
uniquement là. Le client ne reçoit jamais la position ni la distance du livreur ;
l'offre envoyée au livreur ne contient aucune donnée du client.

## API (préfixe `/api/notifications`, JWT obligatoire)

| Méthode | URL | Rôles | Effet |
|---|---|---|---|
| GET | `/` (`page`, `per_page` ≤ 50, `non_lues`) | tous | mes notifications, de la plus récente à la plus ancienne |
| GET | `/non-lues/compte` | tous | `{ "non_lues": n }` |
| POST | `/{id}/lue` | tous | marque UNE de mes notifications (404 si elle n'est pas à moi) |
| POST | `/lues` | tous | marque toutes les miennes, `{ "marquees": n }` |
| POST | `/broadcasting/auth` | client, livreur, marchand | signature Pusher pour `private-{role}.{mon id}` uniquement (403 sinon) |

## Temps réel

- Canaux : `private-client.{id}`, `private-livreur.{id}`, `private-marchand.{id}` ;
  événement `notification` (Echo : `.listen('.notification', ...)`), même forme
  que la ressource REST.
- Navigateur : `ws://localhost:8080/ws/app/{REVERB_APP_KEY}` (la gateway retire
  `/ws`). Origines autorisées : `REVERB_ALLOWED_ORIGINS` (hôtes sans port).
- Les événements client (« whispers ») sont refusés
  (`REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM=none`).
- La diffusion part après le commit ; si Reverb est indisponible, la notification
  reste en base et le frontend la relit (reconnexion, sondage de secours).

## Tests

```
docker compose exec notifications php artisan test
```

`WebSocketTest` se connecte au vrai serveur `notifications-reverb` ; il est
ignoré (skipped) seulement si ce serveur est injoignable.
