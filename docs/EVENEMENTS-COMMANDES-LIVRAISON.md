# Contrat d'événements — commandes ⇄ livraison (SOUK-37)

Exchange RabbitMQ : `souk.events` (topic, durable). Enveloppe commune :

```json
{
  "evenement_id": "uuid",
  "type": "commande.client.validee",
  "survenu_le": "2026-12-19T17:03:00+01:00",
  "correlation_id": "uuid",
  "payload": { }
}
```

Les consommateurs dédupliquent sur `evenement_id` (table `evenements_traites`).

## commandes → livraison (publiés par `commandes`)

Uniquement pour les commandes **client** (`client_id` non nul). Une commande par
fournisseur : un panier multi-fournisseurs produit plusieurs événements.

| Routing key | Quand | Action attendue côté livraison |
|---|---|---|
| `commande.client.validee` | Le client valide son panier | Enregistrer la livraison en attente |
| `commande.client.acceptee` | Le fournisseur accepte | Rendre la livraison disponible / à affecter |
| `commande.client.annulee` | Refus du fournisseur ou annulation | Annuler la livraison |

Payload (identique pour les trois, `statut` reflète l'état de la commande) :

```json
{
  "commande_id": "12",
  "client_id": "50",
  "fournisseur_id": "7",
  "statut": "en_attente",
  "mode_livraison": "livraison",
  "adresse": "12 rue des Oliviers, Fès",
  "telephone_contact": "0611223344",
  "date_souhaitee": "2026-12-20",
  "montant_total": "65.00",
  "lignes": [
    { "produit_id": "101", "produit_nom": "Tomate", "quantite_kg": "4.000" }
  ]
}
```

## livraison → commandes (consommés par `commandes`)

| Routing key | Payload | Effet sur la commande client |
|---|---|---|
| `livraison.statut_modifie` | `{ "commande_id": "12", "statut": "en_cours" }` | `acceptee`/`en_preparation` → `en_livraison` |
| `livraison.statut_modifie` | `{ "commande_id": "12", "statut": "terminee", "date_reelle": "2026-12-20" }` | `acceptee`/`en_preparation`/`en_livraison` → `livree` |

Les autres statuts, les commandes annulées et les commandes marchand sont ignorés
(aucun retour en arrière possible). Queue consommée : `souk.commandes.evenements`
(DLX `souk.events.dlq`), lancée par le service `commandes-worker`.
