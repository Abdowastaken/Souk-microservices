# Événements commandes client ↔ livraison ↔ stock-ventes (SOUK-36)

Ce document décrit le contrat **réel** des messages échangés autour d'une commande
client (`commandes_db.commandes_client`). Il remplace la version de la branche
`feature/api-panier-commande` (b70cf22), qui décrivait des événements
`commande.client.validee / acceptee / annulee` et `livraison.statut_modifie` qu'aucun
service ne produit ni ne consomme.

Référence du consommateur livraison : `services/livraison/app/Messaging/TraitementEvenements.php`
et les événements `LivraisonLivree` / `LivraisonEchouee` (branche `feat/sprint2-livraison`).

## Transport

- Exchange topic durable `souk.events` ; la clé de routage est le `type`.
- Dead-letter exchange `souk.events.dlq` : un message qui échoue est rejeté vers la DLQ.
- Enveloppe commune (`App\Messaging\Enveloppe`) :

```json
{
  "evenement_id": "uuid v4",
  "type": "commande.prete_a_livrer",
  "survenu_le": "2026-12-20T10:15:00+00:00",
  "correlation_id": "uuid v4",
  "payload": { }
}
```

- Idempotence : chaque consommateur insère `evenement_id` dans sa table
  `evenements_traites` dans la même transaction que l'effet métier ; un rejeu est
  acquitté sans effet.

## Publiés par commandes

La publication est synchrone et a lieu **dans la transaction** de la transition :
si RabbitMQ est injoignable, la transition est annulée (503) et le marchand réessaie.
Un message publié dont la transaction échouerait ensuite reste sans danger
(voir « dédoublonnage » de chaque consommateur).

### `commande.prete_a_livrer` → livraison

Publié quand le marchand clique « Prête » sur une commande en **livraison**
(`en_preparation` → `prete_a_livrer`). Aucun événement pour un retrait.

| Champ | Type | Obligatoire pour livraison | Source |
|---|---|---|---|
| `commande_id` | chaîne d'entiers | oui | `commandes_client.id` |
| `client_id` | chaîne d'entiers | oui | `commandes_client.client_id` |
| `client_nom`, `client_prenom` | chaîne ≤ 100 ou null | non | copies d'auth-users (`/interne/clients/{id}`) |
| `marchand_id` | chaîne d'entiers | oui | |
| `marche_id` | chaîne d'entiers ou null | non | marché du stock |
| `mode_livraison` | `"livraison"` | oui (sinon ignoré) | |
| `adresse` | chaîne ≤ 255 | oui | `adresse_livraison` |
| `ville` | chaîne ≤ 100 | oui | |
| `telephone_client` | chaîne ≤ 30 | oui | `telephone_contact` |
| `date_souhaitee` | `AAAA-MM-JJ` ou null | non | |
| `montant_total` | décimal ≥ 0 | non | lignes + frais de livraison |
| `lignes` | tableau | non | `[{stock_id, produit_id, produit_nom, quantite_kg, prix_kg}]` |

Dédoublonnage côté livraison : une seule mission par `commande_id`.
Le test de contrat `CommandeClientTest::test_parcours_livraison_jusqu_a_prete_a_livrer_publie_le_contrat_de_livraison`
applique les règles de `validerPayload()` du consommateur livraison.

### `commande.client.terminee` → stock-ventes

Publié quand la commande devient `retiree` (retrait effectué) ou `livree`
(après `livraison.livree`).

```json
{
  "commande_id": "42", "marchand_id": "3", "marche_id": "1",
  "mode_reception": "livraison", "statut": "livree",
  "montant_total": "36.50", "frais_livraison": "10.00",
  "lignes": [{ "stock_id": "42", "produit_id": "1", "produit_nom": "Tomate", "quantite_kg": "2.000", "prix_kg": "9.00" }]
}
```

stock-ventes crée une vente confirmée `canal = en_ligne` (sans second mouvement de
stock : la quantité est sortie à la réservation) et passe les réservations à
`vendue`. Dédoublonnage : `ventes.commande_client_id` est UNIQUE.

### `commande.client.annulee` et `commande.client.echouee` (sans consommateur)

- `commande.client.annulee` : `{commande_id, client_id, marchand_id, marche_id, mode_reception, statut_precedent, motif}`.
- `commande.client.echouee` : `{commande_id, client_id, marchand_id, marche_id, mode_reception, motif, decision_stock: "en_attente"}`.

Aucun service ne les consomme encore. Ils sont publiés pour le futur service de
notifications (prévenir le marchand qu'une décision de stock est requise) et pour
que livraison puisse un jour retirer une mission annulée (voir « Limites »).

## Consommés par commandes (`commandes-worker`, queue `souk.commandes.evenements`)

### `livraison.livree`

Payload (`LivraisonLivree`) : `{livraison_id, commande_id, livreur_id, date_reelle}`.
Effet : `prete_a_livrer | en_livraison` → `livree`, `statut_paiement = paye`
(paiement à la remise), historique (acteur `systeme`), puis publication de
`commande.client.terminee`.

### `livraison.echouee`

Payload (`LivraisonEchouee`) : `{livraison_id, commande_id, livreur_id, motif}`.
Effet : `prete_a_livrer | en_livraison` → `annulee`, `motif` = motif de l'échec,
`decision_stock = en_attente`. Le stock n'est **pas** remis en vente : le marchand
choisit ensuite `POST /api/commandes/client/{id}/decision-stock`
(`remettre_en_stock` → libération, `perte` → mouvement « perte » sans changer la quantité).

### Règles communes

- Tout autre type est acquitté sans effet (`ignore`).
- Commande inconnue, ou statut qui n'autorise plus la transition (déjà livrée,
  annulée par le marchand) : acquitté et journalisé, jamais de retour en arrière.
- `commande_id` non numérique : rejet vers la DLQ.

## Limites connues

1. livraison ne publie pas encore d'événement « acceptée » ni « démarrée » : la
   commande reste `prete_a_livrer` jusqu'à `livree` ou `echouee`. La transition
   `livraison_demarree` (`prete_a_livrer` → `en_livraison`) existe dans la machine à
   états mais n'est déclenchée par rien. À traiter avec le dispatch (ticket suivant).
2. Le marchand peut annuler une commande `prete_a_livrer` : la mission créée côté
   livraison n'est pas retirée, car livraison ne consomme aucun événement
   d'annulation. `commande.client.annulee` est publié pour le permettre.
