# Cadres photo : catégories, couleurs et ambiances modifiables

## Pourquoi

Les types d'événement, couleurs et ambiances des cadres sont aujourd'hui codés en dur
(enums `FrameCategory`, `FrameColor`, `FrameTheme`). L'équipe doit pouvoir les faire
évoluer elle-même depuis le back-office : ajouter une couleur de saison, retirer une
ambiance, changer l'ordre dans lequel les clients les verront dans le futur catalogue.

## Objectifs

- Depuis la bibliothèque, chaque menu de filtre (Event, Colour, Theme) se termine par
  une entrée **« Manage… »** qui ouvre une fenêtre de gestion de la liste.
- Dans cette fenêtre : **ajouter**, **renommer**, **supprimer** et **réordonner** les
  valeurs ; pour une couleur, choisir aussi son **code hex**.
- Les changements forment un brouillon, enregistré d'un coup par « Save » ; « Cancel »
  les abandonne.
- **Supprimer une valeur portée par des cadres** :
  - couleur ou ambiance : les cadres qui la portaient la perdent ; ceux qui étaient
    publiés repassent en revue ;
  - catégorie d'événement : les cadres la perdent ; seuls ceux qui étaient publiés et
    n'ont **plus aucune** catégorie repassent en revue.
- Avant l'enregistrement, la fenêtre annonce combien de cadres repasseront en revue.
- L'ordre défini ici est celui des menus, de la fiche et, plus tard, du catalogue client.

## Hors périmètre

- Le catalogue client.
- Un historique ou une corbeille des valeurs supprimées.
- La gestion depuis la fiche d'un cadre (seulement depuis les menus de filtre).

## Anti-objectifs

- Qu'une suppression laisse en bibliothèque un cadre publié qui ne peut plus l'être.
- Qu'un « Save » enregistre à moitié : tout passe ou rien.

## Approches envisagées

1. **Une seule table `frame_options`** (retenue) : `kind` (category, color, theme),
   `label`, `hex` (couleurs seulement), `position`. Un contrôleur et une route
   d'enregistrement paramétrés par le genre, une seule fenêtre pour les trois listes.
2. Trois tables séparées : même contrôleur, routes et logique écrits trois fois pour des
   listes qui ne diffèrent que par le hex.
3. Des identifiants texte dans `frames` adossés à des tables de valeurs : aucune
   garantie en base qu'une valeur existe, et un identifiant à générer à chaque ajout.

## Conception

### Données

- **`frame_options`** : `id`, `kind` (string, enum PHP `FrameOptionKind` : `Category`,
  `Color`, `Theme`), `label` (string, 60 caractères max), `hex` (7 caractères,
  nullable : `#rrggbb` en minuscules, obligatoire pour une couleur, nul sinon),
  `position` (entier), timestamps. *Choix de l'implémentation* : pas d'index unique sur
  `(kind, label)` en base ; l'unicité (casse ignorée) est vérifiée sur la liste
  complète envoyée à l'enregistrement, ce qui revient à l'unicité dans le genre et
  permet d'échanger deux libellés en un seul « Save ».
- **`frames.color_id`**, **`frames.theme_id`** : clés étrangères nullables vers
  `frame_options`, `nullOnDelete`, à la place des colonnes texte `color` et `theme`.
- **`frame_category`** (table de liaison `frame_id`, `frame_option_id`, clé primaire
  composée, suppression en cascade des deux côtés) à la place de la colonne JSON
  `frames.categories`.
- **Migration des données** : la migration crée les valeurs actuelles (6 catégories,
  10 couleurs, 5 ambiances, mêmes libellés anglais, hex et ordre que les enums), relie
  les cadres existants à ces valeurs, puis supprime `categories`, `color` et `theme`.
  Les valeurs sont écrites dans la migration elle-même (elle ne dépend pas des enums,
  qui disparaissent). Le `down()` refait l'inverse ; une valeur créée depuis l'admin,
  inconnue des anciens enums, y devient nulle (*choix de l'implémentation*).
- Les enums `FrameCategory`, `FrameColor` et `FrameTheme` sont supprimés.

### Modèles

- `FrameOption` : cast de `kind`, portée par genre triée par `position`.
- `Frame` : relations `color()` et `theme()` (`BelongsTo`) et `categories()`
  (`BelongsToMany` via `frame_category`, triée par `position`).
  `canBePublished()` : au moins une catégorie, une couleur, une ambiance et un fond,
  comme aujourd'hui. `applyChange()` reçoit désormais des identifiants :
  `add_category` / `remove_category` (id d'une catégorie), `color` / `theme` (id ou
  null). La règle « seules les régressions sont refusées » reste.
- `UpdateFrameRequest` et `BulkUpdateFramesRequest` valident ces identifiants : ils
  doivent exister dans `frame_options` **et** être du bon genre. Une valeur supprimée
  entre-temps par un autre admin donne une simple erreur de validation.

### Enregistrement d'une liste

- **Route** `PUT admin/frame-options/{kind}` (nom `admin.frame-options.update`), corps
  `{ options: [{ id?: int, label: string, hex?: string }] }` dans l'ordre voulu.
- **Validation** : au moins une valeur ; libellé requis, 60 caractères max, sans
  doublon dans la liste (casse ignorée) ; `hex` requis et au format `#rrggbb` pour les
  couleurs, interdit sinon ; un `id` fourni doit exister et être du même genre.
- **Application**, dans une transaction : les valeurs absentes de la liste sont
  supprimées, celles sans `id` créées, les autres mises à jour ; `position` suit l'ordre
  reçu. Les identifiants des cadres qui portent une valeur à supprimer sont relevés
  **avant** la suppression ; la base vide ensuite leur clé (`nullOnDelete`) ou leur
  liaison (cascade), quel que soit leur statut. Puis, parmi ces cadres, ceux qui sont
  publiés et ne sont plus publiables repassent en revue (`pending`) ; un cadre masqué
  le reste. Cette règle unique
  donne le comportement voulu pour les trois genres : une catégorie supprimée ne rend
  un cadre non publiable que s'il n'en a plus aucune.
- Réponse : redirection vers la bibliothèque, comme les autres actions de l'écran, avec
  un message flash (`Inertia::flash`, comme `canva_error`) qui donne le nombre de cadres
  repassés en revue ; l'écran l'affiche en toast.

### Écran

- **Props** : la page reçoit `options: { categories: [{ id, label }], colors: [{ id,
  label, hex }], themes: [{ id, label }] }`, triées par `position`. Chaque cadre envoie
  `categories` (liste d'ids), `color` et `theme` (id ou null). Les constantes TypeScript
  `CATEGORIES` / `CATEGORY_LABELS` disparaissent au profit de ces props ;
  `useFrameOptions()` sert les trois listes. Tout le front des cadres passe aux
  identifiants dans ce même changement (règles, mise à jour optimiste, fiche, cartes,
  lignes de revue, actions groupées, filtres, tests navigateur).
- **Menus de filtre** : un séparateur puis « Manage… » (icône de réglages) en dernier
  élément de chaque `FrameFilterMenu`.
- **Fenêtre de gestion**, sur le modèle de la liaison Notion (`notion-link-dialog.tsx` :
  `Dialog`, titre, description, liste encadrée, petites actions en icône, « Cancel » et
  « Save » en pied) :
  - une ligne par valeur : poignée de déplacement, pastille (couleurs : ouvre le
    sélecteur de couleur natif), libellé modifiable sur place, code hex (couleurs), croix
    de suppression ;
  - « + Add a category / colour / theme » en bas de la liste ajoute une ligne vide,
    son libellé prend le focus ;
  - réordonner par glisser-déposer avec `@dnd-kit/sortable` (déjà dans les dépendances)
    et au clavier ;
  - au-dessus du pied, l'annonce « N frames go back to review. » quand le brouillon en
    supprime des valeurs portées ; N ne compte que les cadres publiés qui deviendraient
    non publiables (même règle que le serveur) ; le calcul se fait côté écran, la page
    ayant déjà tous les cadres ;
  - erreurs de validation affichées sous la ligne concernée ; « Save » désactivé pendant
    l'envoi.

### Fabriques, seeder, tests

- `FrameOptionFactory` avec les états `category()`, `color()`, `theme()` ; un seeder
  `FrameOptionSeeder` crée les valeurs par défaut (celles de la migration), appelé par
  `DatabaseSeeder` avant `FrameSeeder`.
- `FrameFactory` relie par défaut une catégorie, une couleur et une ambiance ; l'état
  `unclassified()` les retire ; un moyen simple de donner des catégories précises aux
  tests remplace `['categories' => [FrameCategory::Wedding]]`.
- Tests Feature de la route d'enregistrement (création, renommage, ordre, suppression et
  retour en revue selon le genre, validation, transaction) ; tests navigateur de la
  fenêtre (ajout, renommage, suppression avec annonce, réordonnancement, annulation).

## Laissé à l'implémentation

- Le détail visuel de la fenêtre dans le style de la fenêtre Notion.
- La forme exacte des helpers de fabrique pour les catégories.
- Le contenu du toast de confirmation.
