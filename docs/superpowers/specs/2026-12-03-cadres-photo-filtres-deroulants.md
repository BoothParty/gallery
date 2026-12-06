# Cadres photo : filtres de la bibliothèque en menus déroulants

## Pourquoi

Dans la bibliothèque du back-office, les filtres par événement, couleur et ambiance
s'empilent en trois rangées de pilules : c'est encombrant. Trois menus déroulants
compacts prennent leur place, sur le modèle de la maquette client. Ils préparent aussi
la PR suivante, qui ajoutera en bas de chaque menu un bouton « Régler » pour gérer les
valeurs (ajout, suppression, ordre).

## Objectifs

- Une seule ligne de filtres : recherche, **Event ▾**, **Colour ▾**, **Theme ▾**,
  format (segmenté, inchangé), « Select all » et le compteur.
- Chaque menu est à choix unique ; la première option, « All events » / « All
  colours » / « All themes », retire le filtre.
- Chaque option affiche le nombre de cadres de la bibliothèque qui la portent, comme
  les pilules d'événement aujourd'hui ; les couleurs affichent aussi leur pastille.
- Le bouton du menu affiche la valeur choisie (avec la pastille pour une couleur) et
  reste en évidence tant qu'un filtre est actif.
- Le comportement des filtres ne change pas : ils se combinent entre eux, avec le
  format et avec la recherche.

## Hors périmètre

- Le bouton « Régler » et la gestion des valeurs : PR suivante. Décision déjà prise
  pour elle : supprimer une valeur portée par des cadres les renvoie en revue, cette
  valeur vidée.
- La fiche d'un cadre (pilules et pastilles inchangées).

## Approches

1. **`DropdownMenu` avec un groupe radio** (retenue) : le composant
   `components/ui/dropdown-menu.tsx` déjà utilisé par la barre d'actions groupées ;
   accepte pastilles et compteurs dans les options.
2. `<select>` natif : ne sait pas afficher de pastille.
3. `Select` de `components/ui/select.tsx` ou une liste à recherche : rien de plus utile
   pour 5 à 10 valeurs, et moins proche du menu des actions groupées.

## Laissé à l'implémentation

- Un seul composant de filtre déroulant réutilisé pour les trois menus.
- Attributs de test stables : le bouton porte `data-filter="category|color|theme"`, chaque
  option garde `data-category-filter` / `data-color-filter` / `data-theme-filter` avec sa
  valeur (`all` pour l'option qui retire le filtre) ; les tests navigateur ouvrent le menu
  puis cliquent l'option.
