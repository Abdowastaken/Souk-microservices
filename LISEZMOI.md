# SOUK-36 → SOUK-39 (Hanae) — mode d'emploi

Contenu :
- `A-nouveaux-fichiers/`  : fichiers NOUVEAUX → à copier à la racine du repo (aucun risque d'écraser quelque chose).
- `modifications.patch`   : modifications des fichiers EXISTANTS (11 fichiers) → à appliquer avec git (garde le travail des autres).
- `B-fichiers-modifies-complets/` : les mêmes 11 fichiers en version complète, seulement en secours.

## 1. Branche
    git checkout main
    git pull origin main
    git checkout -b feature/SOUK-36-39-panier-commandes-client

## 2. Copier les nouveaux fichiers
Copier le CONTENU de `A-nouveaux-fichiers/` dans la racine du repo (fusionner les dossiers).

## 3. Appliquer les modifications
    git apply --check --ignore-whitespace modifications.patch
    git apply --ignore-whitespace modifications.patch
Si `--check` échoue sur un fichier (quelqu'un l'a modifié dans main), ouvrir ce fichier dans
`B-fichiers-modifies-complets/` et reporter à la main les lignes ajoutées (le patch les montre avec `+`).

## 4. Lancer et tester
    copy .env.example .env          (si pas déjà fait)
    docker compose up -d --build
    docker compose run --rm liquibase     # applique 008, 009, 010
    docker compose up -d --build commandes commandes-worker
    docker compose exec commandes php artisan test
    cd frontend ; npm install ; npm run lint ; npm run build

## 5. Commits (un par ticket) puis push
    git add database services/commandes/app/Models/Panier.php ... (ou git add -A puis commits séparés)
    git commit -m "SOUK-36: API panier et commandes client (service commandes)"
    git commit -m "SOUK-37: événements commande.client.* et consommateur livraison.statut_modifie"
    git commit -m "SOUK-38: interface panier et tunnel de validation"
    git commit -m "SOUK-39: historique des commandes client et tests"
    git push -u origin feature/SOUK-36-39-panier-commandes-client
Puis Pull Request vers main.
