# Cadres photo : écran d'administration

Date : 2026-11-29

## Contexte

Deuxième PR de l'épopée « cadres photo » (voir
`2026-11-29-cadres-photo-backend.md`), empilée sur la PR #213 qui pose les
modèles `Frame` / `FramePage` et leurs règles métier.

Il s'agit de reproduire dans le back-office l'écran « Cadres photo » de la
maquette (canvas « Configuration livre d'or audio », page « Backoffice admin »,
écran `frames`). Les données sont fausses mais vivent en base : un seeder de
démo s'appuie sur les factories, et l'écran lit les vrais `Frame`. Les actions
ne sont pas encore enregistrées. La PR suivante les branchera, et la synchro
Canva viendra dans une PR séparée.

## Objectifs

- Une entrée « Frames » dans la barre latérale (groupe Administration) et une
  route `admin.frames.index`.
- L'écran de la maquette, en entier :
  - en-tête avec la source Canva et un bouton « Sync » (inactif) ;
  - onglets **Library**, **To review** et **Ignored**, avec leurs compteurs ;
  - **Library** : bandeau « N new Canva designs to review » qui mène à l'onglet
    To review, recherche, filtre de format (All / Portrait / Landscape),
    filtres de catégorie avec compteurs, grille de cartes, sélection multiple
    et barre d'actions groupées (catégories, format, show, hide, clear) ;
  - **To review** : une ligne par design, avec les miniatures des pages,
    « P1 → ×1 », les catégories, le format, l'avertissement et les boutons
    Ignore, Review et Publish (Publish désactivé tant que le cadre n'est pas
    publiable) ;
  - **Ignored** : une ligne par design, avec « Back to review » ;
  - **tiroir de détail** (`Sheet`) : nom modifiable, lien « Open in Canva »,
    aperçu par variante, association page → ×1 / ×4 / Ignore, catégories,
    format (avec « Detected from Canva: … »), interrupteur de visibilité
    client, et pied qui dépend du statut (Ignore + Publish, Remove from library
    + Done, Back to review).
- Toutes les interactions modifient l'**état local** de la page et affichent
  le toast de la maquette. Rien n'est enregistré : un rechargement revient aux
  données en base.
- Un seeder de démo qui reprend les cadres de la maquette.

## Non-objectifs

- Enregistrer les actions (routes d'écriture) : PR suivante.
- Synchronisation Canva et vrais aperçus PNG.
- Catalogue client.
- Pagination : quelques dizaines de cadres, tout est chargé d'un coup.

## Approches envisagées pour les fausses données

1. **Vraies requêtes sur `Frame` et seeder de démo** (retenue). La forme des
   props est la vraie dès maintenant, et il ne reste presque rien à jeter.
2. Tableau en dur dans le contrôleur, à la forme des futures props.
3. Fichier TypeScript côté front, route sans props.

Retenue : la 1, puisque la branche part déjà de la PR back-end.

## Conception

### Back

- `App\Http\Controllers\Admin\FrameController@index` rend
  `admin/frames/index` avec `...sidebarData()` et `frames` : tous les cadres,
  quel que soit leur statut, pages incluses (`with('pages')`), du plus récent
  au plus ancien.
- `App\Http\Resources\FrameResource` (et la forme de chaque page) :

```
id (uuid), name, status, hidden (bool), orientation, width, height,
categories: string[], published_at, created_at,
canva: { design_id, title, edit_url, updated_at },
can_be_published (bool), missing_variants: ("x1"|"x4")[],
pages: [{ id, position, photo_slots, variant, image_url (null tant qu'il n'y a pas d'export) }]
```

  `can_be_published` et `missing_variants` sont calculés à partir des pages
  déjà chargées, sans requête par cadre. Côté front, les mêmes règles sont
  recalculées sur l'état local après chaque modification.
- Route : `Route::resource('frames', FrameController::class)->only(['index'])`
  dans le groupe admin.
- `FrameSeeder` appelé par `DatabaseSeeder` hors production : les 14 cadres
  de bibliothèque, les 3 à traiter et 1 ignoré de la maquette (noms, titres
  Canva, catégories, orientations, pages et nombre d'emplacements). Deux cadres
  masqués, et un cadre à traiter sans catégorie.

### Front

- `resources/js/pages/admin/frames/index.tsx` : la page, ses onglets et l'état
  local.
- `resources/js/components/frames/` : `frame-preview.tsx` (l'aperçu),
  `frame-card.tsx`, `frame-review-row.tsx`, `frame-sheet.tsx`,
  `frame-bulk-bar.tsx`, et `frame-rules.ts` (libellés des catégories,
  `canBePublished`, `missingVariants`, `warningFor`, `assignVariant`). Le
  découpage exact est laissé au constructeur.
- **Aperçu** : l'image de la page si `image_url` est renseigné. Sinon, un
  rectangle au ratio du cadre avec les emplacements photo dessinés en grille,
  d'après `photo_slots` (1 = un grand emplacement, 4 = une grille 2×2, 0 =
  aucun), plus le nom du cadre en légende. Cette version de repli restera
  utile après la synchro, pour les pages sans export.
- **Libellés anglais** :

  | Catégorie | Libellé |
  |---|---|
  | wedding | Wedding |
  | birthday | Birthday |
  | baptism | Baptism |
  | corporate | Corporate |
  | party | Party |
  | holidays | Holidays |

  Formats : Portrait / Landscape. Variantes : ×1 / ×4.
- **Badge « New »** sur les cartes publiées depuis moins de 7 jours ; badge
  « Hidden from clients » sur les cartes masquées (prioritaire).
- **Avertissements** (repris de la maquette, en anglais), dans cet ordre :
  aucune catégorie, plusieurs pages à 1 emplacement, aucune page associée, pas
  de ×4, pas de ×1.
- **Bouton « Sync »** désactivé, avec une infobulle « Canva sync is coming
  soon ».
- Composants shadcn existants (`Sheet`, `Tabs`, `Badge`, `Checkbox`,
  `DropdownMenu`, `Input`, `Button`, `sonner`). Pas de nouvelle dépendance.

### Tests

- Feature : la page renvoie tous les cadres, avec la forme de
  `FrameResource` (assertions Inertia) ; `can_be_published` et
  `missing_variants` sont justes ; un invité est redirigé vers la connexion.
- Feature : le seeder crée les cadres attendus (comptes par statut).
- Navigateur (`tests/Web/AdminFramesTest.php`) : onglets et compteurs, filtre
  par catégorie et recherche, ouverture du tiroir et association d'une page à
  ×4, publication depuis To review (le cadre passe dans Library), action
  groupée « Hide », pas d'erreur JavaScript.

## Laissé au constructeur

- Le découpage exact des composants.
- Le détail visuel, tant qu'il reprend la maquette avec les tokens shadcn du
  thème admin.
