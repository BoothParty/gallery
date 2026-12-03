# Cadres photo : couleur et ambiance

## Pourquoi

La page client « Cadres photo » (maquette du projet de design, écran « Cadres photo »)
laisse filtrer les cadres par type d'événement, par **ambiance** et par **couleur**,
avec une pastille colorée. Le back-office ne connaît aujourd'hui que le type
d'événement (`FrameCategory`, plusieurs par cadre). Il faut rattacher à chaque cadre
une couleur et une ambiance, les rendre obligatoires et filtrables dans l'admin, pour
que le catalogue client puisse s'en servir.

## Objectifs

- Un cadre a **une seule couleur** et **une seule ambiance**.
- Une couleur porte un **code hex** (celui de la pastille).
- Les deux sont **obligatoires pour publier** : un cadre publié les garde, comme le
  type d'événement aujourd'hui.
- **Filtrables** dans la bibliothèque du back-office, comme les types d'événement.

## Hors périmètre

- La définition dynamique des valeurs (ajout, renommage, couleur modifiable depuis
  l'admin) : PR suivante.
- Le catalogue client lui-même.
- Le passage du type d'événement en valeurs dynamiques.

## Approches envisagées

1. **Deux colonnes et deux enums** (retenue). `frames.color` et `frames.theme`, enums
   `FrameColor` (avec `hex()`) et `FrameTheme`, sur le modèle de `FrameCategory`. Pour
   la PR dynamique, les valeurs des enums deviennent les clés de deux tables : la
   migration des données est directe.
2. Une taxonomie générique dès maintenant (table de classements typés) : construit
   l'infrastructure de la PR suivante, avec des enums par-dessus pour rien.
3. Une colonne JSON d'attributs : perd la validation et l'index pour filtrer.

## Valeurs

Reprises de la maquette. L'identifiant est stocké en base ; le libellé est celui de
l'admin, en anglais comme le reste de l'écran (choix de l'implémentation).

| `FrameColor` | Libellé | Hex |
|---|---|---|
| `creme` | Cream & gold | `#d9c49e` |
| `sauge` | Sage green | `#8a9b7a` |
| `rose` | Dusty pink | `#e2b4ab` |
| `terracotta` | Terracotta | `#c0643c` |
| `bleu` | Blue | `#7f9fc0` |
| `blanc` | Black & white | `#171512` |
| `nuit` | Night & gold | `#2b3142` |
| `sapin` | Fir green | `#24453a` |
| `pop` | Pop yellow | `#f2c94c` |
| `disco` | Neon | `#e66bb4` |

| `FrameTheme` | Libellé |
|---|---|
| `boheme` | Boho & nature |
| `elegant` | Elegant & classic |
| `festif` | Festive & colourful |
| `minimal` | Minimalist |
| `nuit` | Night & glitter |

## Conception

- **Données** : deux colonnes `string` nullables et indexées sur `frames`, `color` et
  `theme`, castées en `FrameColor` / `FrameTheme`. Un design importé de Canva arrive
  sans couleur ni ambiance, à renseigner pendant la revue.
- **Valeurs côté écran** : la page reçoit la liste des couleurs (valeur, libellé, hex)
  et des ambiances (valeur, libellé) du serveur, depuis les enums. La PR dynamique
  n'aura qu'à changer la source, sans toucher au front.
- **Règle de publication** : `Frame::canBePublished()` exige en plus une couleur et
  une ambiance. Le message de `FrameNotPublishable` devient « needs a category, a
  colour, a theme and a background page … ». `canBePublished()` et `warningFor()` côté
  TypeScript suivent : après « No category: pick one before publishing. » viennent
  « No colour: pick one before publishing. » puis « No theme: pick one before
  publishing. ». `ensureStillPublishable()` refuse de retirer la couleur ou l'ambiance
  d'un cadre publié.
- **Modifications** : `UpdateFrameRequest` et `Frame::applyChange()` acceptent `color`
  et `theme` (une valeur, ou null pour vider). Les actions groupées gagnent « couleur »
  et « ambiance », exclusives des autres comme aujourd'hui.
- **Fiche** : une rangée de pastilles de couleur (une seule active) et des pilules
  d'ambiance (une seule active), sous les types d'événement.
- **Bibliothèque** : un filtre couleur (pastilles) et un filtre ambiance, à côté des
  pilules d'événement ; sur la carte, la pastille de couleur et l'ambiance avec les
  badges d'événement.
- **Revue** : l'avertissement de la ligne signale aussi l'absence de couleur ou
  d'ambiance.
- **Fabriques et seeder** : une couleur et une ambiance au hasard par défaut ; un état
  pour un cadre qui n'en a pas.

## Laissé à l'implémentation

Le détail visuel des contrôles (taille des pastilles, emplacement exact des filtres),
dans le style des contrôles existants (`pill`, `segment`, `CategoryBadges`).
