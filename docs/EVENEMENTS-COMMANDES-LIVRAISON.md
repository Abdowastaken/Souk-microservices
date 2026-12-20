# Événements commandes client ↔ livraison ↔ stock-ventes

Ce document décrit le contrat **réel** des messages échangés autour d'une commande
client (`commandes_db.commandes_client`) et de sa mission de livraison
(`livraison_db.livraisons`) : SOUK-36 (commande sur le stock du marchand), puis
dispatch des livreurs un par un, suivi GPS et alerte de proximité.

Références :
- producteur commandes : `services/commandes/app/Services/EvenementsCommandeClient.php` ;
- consommateur commandes : `services/commandes/app/Messaging/TraitementEvenements.php` ;
- producteur livraison : `services/livraison/app/Events/EvenementLivraison.php`
  (types) et `ServiceLivraisons::payload()` (champs communs) ;
- consommateur livraison : `services/livraison/app/Messaging/TraitementEvenements.php`.

## Transport

- Exchange topic durable `souk.events` ; la clé de routage est le `type`.
- Dead-letter exchange `souk.events.dlq` : un message qui échoue est rejeté vers la DLQ.
- Enveloppe commune (`App\Messaging\Enveloppe`) :

```json
{
  "evenement_id": "uuid v4",
  "type": "commande.prete_a_livrer",
  "survenu_le": "2026-12-20T10:15:00+01:00",
  "correlation_id": "uuid v4",
  "payload": { }
}
```

- **Outbox transactionnelle** (commandes et livraison, table `outbox_evenements`) :
  l'événement est écrit dans la **même transaction** que le changement d'état ;
  il n'existe donc que si la transition est validée. Un relais le publie ensuite
  sur RabbitMQ, dans l'ordre d'écriture, avec reprises (2^n s, 60 s au plus) :
  `commandes-outbox` (`php artisan outbox:relayer`) et `livraison-ticker`
  (`php artisan livraison:ticker`). RabbitMQ arrêté : les transitions
  continuent, les événements partent au retour du broker.
  Jauges Prometheus : `souk_outbox_evenements_en_attente{service}` et
  `souk_outbox_plus_ancien_secondes{service}` (alerte `OutboxBloquee` > 120 s).
- Idempotence : chaque consommateur insère `evenement_id` dans sa table
  `evenements_traites` dans la même transaction que l'effet métier ; un rejeu
  (y compris une republication par le relais) est acquitté sans effet.

Les événements de **gros** (`commande.receptionnee`, `fournisseur.suspendu`) gardent
leur publication directe ; ils ne sont pas concernés par ce document.

## Publiés par commandes

### `commande.prete_a_livrer` → livraison

Publié quand le marchand clique « Prête » sur une commande en **livraison**
(`en_preparation` → `prete_a_livrer`, `livraison_etape = recherche`). Avant la
transition, commandes lit la fiche interne du marché (`GET marche:/interne/marches/{id}`) :
un marché sans coordonnées GPS renvoie **409 `marche_sans_coordonnees`** et rien
n'est publié. Aucun événement pour un retrait.

| Champ | Type | Obligatoire pour livraison | Source |
|---|---|---|---|
| `commande_id` | chaîne d'entiers | oui | `commandes_client.id` |
| `client_id` | chaîne d'entiers | oui | |
| `client_nom`, `client_prenom` | chaîne ≤ 100 ou null | non | copies d'auth-users |
| `marchand_id` | chaîne d'entiers | oui | |
| `marche_id` | chaîne d'entiers ou null | non | marché du stock |
| `mode_livraison` | `"livraison"` | oui (sinon ignoré) | |
| `adresse` | chaîne ≤ 255 | oui | `adresse_livraison` |
| `ville` | chaîne ≤ 100 | oui | |
| `telephone_client` | chaîne ≤ 30 | oui | `telephone_contact` |
| `date_souhaitee` | `AAAA-MM-JJ` ou null | non | |
| `montant_total` | décimal ≥ 0 | non | lignes + frais |
| `lignes` | tableau | non | `[{stock_id, produit_id, produit_nom, quantite_kg, prix_kg}]` |
| `note` | chaîne ≤ 500 ou null | non | note du client |
| `frais_livraison` | décimal ≥ 0 | non | |
| `destination_latitude`, `destination_longitude` | nombres (les deux ou aucun) | non | repère posé par le client |
| `marche_nom` | chaîne ≤ 150 | non | fiche interne du marché |
| `marche_ville` | chaîne ≤ 100 | non | idem |
| `marche_latitude`, `marche_longitude` | nombres (les deux ou aucun) | non | idem |

Les champs ajoutés pour le dispatch sont **facultatifs** pour le consommateur :
l'ancien format reste accepté. Sans point de départ, livraison lit lui-même la
fiche du marché (`marche_id`) ; sans destination, l'alerte des 100 m est impossible.

Dédoublonnage côté livraison : une seule mission par `commande_id`.
Tests de contrat : `CommandeClientTest::test_parcours_livraison_jusqu_a_prete_a_livrer_publie_le_contrat_de_livraison`
(commandes) et `LivraisonTest::test_nouveau_format_prete_a_livrer_garde_destination_frais_note_et_marche`
(livraison).

### `commande.client.annulee` → livraison

`{commande_id, client_id, marchand_id, marche_id, mode_reception, statut_precedent, motif}`.

Effet côté livraison : si la mission est `a_affecter` ou `acceptee` (le livreur
n'a pas encore récupéré la commande), elle passe `annulee`, les offres en attente
sont annulées et le livreur engagé redevient disponible ; un
`livraison.offre_annulee` le prévient. Mission déjà `en_cours` : ignorée et
journalisée (le marchand ne peut d'ailleurs plus annuler à ce stade : 409).

### `commande.client.terminee` → stock-ventes

Publié quand la commande devient `retiree` ou `livree`.

```json
{
  "commande_id": "42", "marchand_id": "3", "marche_id": "1",
  "mode_reception": "livraison", "statut": "livree",
  "montant_total": "36.50", "frais_livraison": "10.00",
  "lignes": [{ "stock_id": "42", "produit_id": "1", "produit_nom": "Tomate", "quantite_kg": "2.000", "prix_kg": "9.00" }]
}
```

stock-ventes crée une vente confirmée `canal = en_ligne`. Dédoublonnage :
`ventes.commande_client_id` UNIQUE.

### `commande.client.echouee` → notifications

`{commande_id, client_id, marchand_id, marche_id, mode_reception, motif, decision_stock: "en_attente"}`.

## Publiés par livraison

Tous les payloads `livraison.*` portent :

```json
{
  "livraison_id": "12", "commande_id": "42", "client_id": "81", "marchand_id": "3",
  "livreur_id": "82", "marche_id": "1", "etape": "vers_marche"
}
```

`livreur_id` est `null` tant qu'aucun livreur n'est engagé (sauf pour les
événements d'offre, où il désigne le livreur sollicité). `etape` vaut
`recherche | sans_livreur | vers_marche | vers_client | arrive | livree | echec | annulee`.
**Aucun événement ne contient la position GPS du livreur.**

| Type | Quand | Champs en plus | Consommateurs |
|---|---|---|---|
| `livraison.offre_envoyee` | une offre part vers UN livreur (30 s) | `offre_id, tour, rang, expire_le, delai_s, marche_nom, distance_livreur_marche_m, distance_marche_client_m, frais_livraison` (aucune donnée du client) | notifications (livreur) |
| `livraison.offre_expiree` | 30 s sans réponse | `offre_id, tour` | notifications (livreur) |
| `livraison.offre_annulee` | commande annulée | `offre_id` (null pour une course), `tour`, `course_annulee` | notifications (livreur) |
| `livraison.acceptee` | un livreur accepte | `offre_id, livreur_prenom` | commandes (`vers_marche`), notifications |
| `livraison.demarree` | « Récupérée » | — | commandes (`en_livraison`, `vers_client`), notifications |
| `livraison.proche` | livreur ≤ 100 m de la destination, précision ≤ 80 m, une seule fois | `distance_m, rayon_m` | commandes (`arrive`), notifications (alerte client) |
| `livraison.livree` | « Livrée » | `date_reelle` | commandes (`livree`, paiement), notifications |
| `livraison.echouee` | échec signalé ou client injoignable | `motif` (`client_injoignable` ou texte libre), `decision_stock_requise: true` | commandes (`annulee`, décision de stock), notifications |
| `livraison.sans_livreur` | aucun candidat ou `MAX_OFFRES` atteint | `raison` (`aucun_livreur_disponible`, `offres_epuisees`, `marche_sans_coordonnees`), `offres_envoyees` (dans le tour), `tour` | commandes (`sans_livreur`), notifications (marchand) |
| `livraison.recherche_relancee` | le marchand relance une mission « sans livreur » | `tour` (numéro du nouveau tour) | commandes (`recherche`) |

## Consommés par commandes (`commandes-worker`, queue `souk.commandes.evenements`)

| Type | Effet sur `commandes_client` |
|---|---|
| `livraison.acceptee` | `livraison_etape = vers_marche` (si `prete_a_livrer`) |
| `livraison.demarree` | transition `livraison_demarree` : `prete_a_livrer` → `en_livraison`, `livraison_etape = vers_client` |
| `livraison.proche` | `livraison_etape = arrive` (si `en_livraison`) |
| `livraison.sans_livreur` | `livraison_etape = sans_livreur` (si `prete_a_livrer`) |
| `livraison.recherche_relancee` | `livraison_etape = recherche` (si `prete_a_livrer`) |
| `livraison.livree` | `prete_a_livrer` ou `en_livraison` → `livree`, `statut_paiement = paye`, puis `commande.client.terminee` |
| `livraison.echouee` | `prete_a_livrer` ou `en_livraison` → `annulee`, `decision_stock = en_attente` ; le stock n'est **pas** remis en vente |

Règles communes : tout autre type est acquitté sans effet ; commande inconnue ou
statut incompatible (message tardif) : acquitté et journalisé, jamais de retour
en arrière ; `commande_id` non numérique : DLQ.

## Consommés par notifications (`notifications-consumer`, queue `souk.notifications.evenements`)

Chaque événement devient une ou plusieurs lignes de `notifications_db.notifications`
(textes rédigés en français par `RedactionNotifications`), écrites dans la même
transaction que `evenements_traites` ; la diffusion Reverb a lieu **après** le
commit, sur le canal privé du destinataire (`private-client.{id}`,
`private-livreur.{id}`, `private-marchand.{id}`, événement `notification`). Une
panne de Reverb n'empêche pas l'acquittement : la notification reste en base.

| Type | Destinataire | Type de notification |
|---|---|---|
| `commande.prete_a_livrer` (mode livraison) | client | `commande.prete` |
| `livraison.offre_envoyee` | livreur sollicité | `offre.recue` (`offre_id, expire_le, delai_s`, distances, frais ; aucune donnée du client) |
| `livraison.offre_expiree` | livreur | `offre.expiree` |
| `livraison.offre_annulee` | livreur | `offre.annulee` ou `course.annulee` |
| `livraison.acceptee` | client et marchand | `livraison.livreur_trouve` (le prénom du livreur n'est donné qu'au marchand) |
| `livraison.demarree` | client | `livraison.en_route` |
| `livraison.proche` | client | `livraison.proche` : « Votre livreur est à moins de 100 m, préparez-vous à récupérer votre commande. » (ni distance, ni position) |
| `livraison.livree` | client | `livraison.livree` |
| `livraison.echouee` | client | `livraison.echouee` |
| `livraison.sans_livreur` | marchand | `livraison.sans_livreur` |
| `commande.client.echouee` | marchand | `commande.decision_stock_requise` |

Un payload sans destinataire numérique part en DLQ sans être marqué traité ;
`commande.prete_a_livrer` en retrait est acquitté sans notification.

### Tours de recherche

Une mission commence au tour 1 (`livraisons.tour_recherche`). Chaque relance du
marchand ouvre le tour suivant : dans un tour, un livreur reçoit au plus une
offre pour la mission (UNIQUE `livraison_id, tour, livreur_id`) ; d'un tour à
l'autre, il peut la recevoir de nouveau, y compris après un refus ou une
expiration. `MAX_OFFRES` se compte par tour, et seule une offre du tour en
cours peut être acceptée ou refusée (409 `offre_expiree` sinon). `rang` reste
l'ordre d'envoi sur toute la mission. Une relance hors « sans livreur » (y
compris un second clic simultané) répond 409 `relance_impossible`.

## Limites connues

1. Course entre « Récupérée » et une annulation du marchand au même instant : les
   deux services peuvent diverger (commande `annulee`, mission `en_cours`).
   Chaque côté journalise le message ignoré ; à surveiller.
2. Une relance sans aucun livreur disponible n'est marquée « sans livreur » qu'au
   passage suivant du ticker (2 s par défaut) : c'est ce délai qui rend un double
   clic inoffensif (le second reçoit 409).
