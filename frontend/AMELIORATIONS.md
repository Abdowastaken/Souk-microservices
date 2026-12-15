# Souk – frontend : améliorations ajoutées

Rien n'a été supprimé : design, couleurs, API, routes et écrans existants sont conservés.
React (JavaScript, pas de TypeScript) + Tailwind + **recharts** (seule dépendance ajoutée).

## Lancer
```bash
npm install      # installe aussi recharts
npm run dev      # ou npm run build
```

## 1. Tableaux de bord (onglet « Tableau de bord », premier onglet de chaque espace)
| Espace | Fichier | Contenu principal |
|---|---|---|
| Fournisseur | `src/pages/fournisseur/DashboardSection.jsx` | CA, commandes, volume, taux d'acceptation, encaissements, entonnoir de commande, radar de performance, top produits, offres par qualité, strikes par marché, réclamations, carte de chaleur |
| Administrateur | `src/pages/admin/DashboardSection.jsx` | volume d'affaires, utilisateurs par rôle (filtre croisé sur la courbe d'inscriptions), validation fournisseurs, fournisseurs par type/ville, activité et abonnements par marché, échéances, top fournisseurs |
| Responsable | `src/pages/responsable/DashboardSection.jsx` | occupation des boutiques, recouvrement des loyers (jauge), loyers sur 6 mois, indice de fiabilité des fournisseurs, strikes, écarts de poids vs tolérance, réclamations |
| Marchand (bonus) | `src/pages/marchand/DashboardSection.jsx` | ventes vs achats, stock vs seuil, produits les plus vendus, loyers, meilleures offres |

Façon « Power BI » : tuiles KPI avec variation et mini-courbe, segment de période (7 j / 30 j / 90 j / 12 mois),
clic sur un donut = filtre croisé du tableau ou du graphique voisin, infobulles, barres de données dans les tableaux.
Tout est calculé à partir des routes existantes (aucune route backend à ajouter).
La case **« Données d'exemple »** affiche des données fictives (utile pour la soutenance quand la base est vide).
Composants réutilisables : `src/components/dashboard/`. Calculs : `src/lib/analytique.js`.

## 2. Photos des offres (localStorage)
- Fournisseur → *Mes offres* : zone de dépôt (jusqu'à 4 photos, redimensionnées/compressées en JPEG ≈ 80 Ko), photo principale, retrait.
- Stockage : `src/services/photosOffres.js`, clé `souk.photos.offre.<id>`. Les photos sont donc visibles **dans le même navigateur**
  (démo fournisseur → marchand sur la même machine). Pour passer à un vrai backend, ne remplacer que ce fichier.
- Marchand → *Catalogue* : chaque offre affiche sa photo (celle du fournisseur, sinon une photo réelle du produit),
  clic = visionneuse plein écran (flèches, Échap).
- Photos réelles de 25 produits dans `public/catalogue/` (jeux de données GitHub MIT, voir `LISEZMOI.txt` pour les crédits).

## 3. Classement par qualité (marchand)
`src/lib/qualite.js` : Extra > Première > Deuxième, **tous fournisseurs confondus** ; à qualité égale, prix le plus bas d'abord.
Vue « Cartes & photos » (par défaut, sections par niveau avec rang #1, #2…) ou « Tableau » (l'ancien tableau, conservé avec rang et photo).
Autres tris possibles : prix croissant/décroissant, quantité disponible.

## 4. Animations au défilement
`src/components/Reveal.jsx`, `src/hooks/useDansVue.js`, `src/hooks/useDefilement.js`, styles ajoutés en fin de `theme.css`.
Apparitions en cascade (haut, gauche, droite, zoom, rotation), parallaxe sur 3 couches du héros, compteurs animés,
en-tête collant qui se floute, barre de progression de lecture, bandeau défilant de photos réelles, barres/graphiques
qui se dessinent à l'arrivée à l'écran, cartes de l'application qui apparaissent au scroll.
Désactivées si le système demande « réduire les animations ».

## Fichiers existants modifiés (ajouts uniquement)
`components/ui.jsx` (Carte animée), `components/AppLayout.jsx` (barre de progression), `pages/public/LandingPage.jsx`,
`pages/*/…Page.jsx` (onglet dashboard), `pages/fournisseur/OffresSection.jsx` (photos), `pages/marchand/OffresSection.jsx` (cartes + classement),
`styles/theme.css` (animations), `package.json` (recharts).
