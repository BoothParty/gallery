# Catégories, couleurs et ambiances modifiables — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remplacer les enums de catégories, couleurs et ambiances par une table `frame_options` gérée depuis une fenêtre « Manage… » des menus de filtre.

**Architecture:** Une table `frame_options` (genre, libellé, hex, position) ; les cadres pointent vers leur couleur et leur ambiance (`color_id`, `theme_id`) et vers leurs catégories via `frame_category`. Une route `PUT admin/frame-options/{kind}` enregistre une liste entière d'un coup et renvoie en revue les cadres publiés devenus non publiables. Le front des cadres passe aux identifiants et gagne une fenêtre de gestion sur le modèle de `notion-link-dialog.tsx`.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia v2, React 19, Tailwind v4, `@dnd-kit/core` + `@dnd-kit/sortable` (déjà installés), Pest 4 (Feature + navigateur).

**Spec:** `docs/superpowers/specs/2026-12-03-cadres-photo-valeurs-dynamiques.md`

## Global Constraints

- Sail pour toute commande ; Sail tourne avec `FORWARD_DB_PORT=33060` (s'il est arrêté : `FORWARD_DB_PORT=33060 vendor/bin/sail up -d` ; ne jamais arrêter d'autres conteneurs). `make:` artisan pour les nouveaux fichiers PHP ; Pint ; PHPDoc plutôt que commentaires en ligne.
- Pas de serveur Vite ; `public/hot` ne doit pas exister. Tests navigateur : `vendor/bin/sail npm run build` puis `tests/Web/AdminFramesTest.php` seul ; jamais deux suites en parallèle.
- Aucune dépendance ajoutée.
- `FrameOptionKind` : `Category = 'category'`, `Color = 'color'`, `Theme = 'theme'`.
- Valeurs par défaut (libellé, hex, dans cet ordre) — catégories : Wedding, Birthday, Baptism, Corporate, Party, Holidays ; couleurs : Cream & gold `#d9c49e`, Sage green `#8a9b7a`, Dusty pink `#e2b4ab`, Terracotta `#c0643c`, Blue `#7f9fc0`, Black & white `#171512`, Night & gold `#2b3142`, Fir green `#24453a`, Pop yellow `#f2c94c`, Neon `#e66bb4` ; ambiances : Boho & nature, Elegant & classic, Festive & colourful, Minimalist, Night & glitter.
- Correspondance des anciennes valeurs (pour la migration) — catégories `wedding birthday baptism corporate party holidays` ; couleurs `creme sauge rose terracotta bleu blanc nuit sapin pop disco` ; ambiances `boheme elegant festif minimal nuit` ; chacune vers le libellé de même rang ci-dessus.
- Libellé : 60 caractères max ; hex `#rrggbb` en minuscules, requis pour une couleur, interdit sinon.
- Textes de la fenêtre : titres « Events », « Colours », « Themes » ; description « The values frames can carry, in the order shown everywhere. » ; ajout « Add an event », « Add a colour », « Add a theme » ; annonce « 1 frame goes back to review. » / « N frames go back to review. » ; boutons « Cancel », « Save » ; entrée de menu « Manage… ».
- Toast après enregistrement : « Events saved » / « Colours saved » / « Themes saved », suivi de « , N frame(s) back to review » quand N > 0 (via `plural()` de `frame-rules.ts`).
- Commits en français, conventionnels, terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Pas de push.

## Review Focus

- Échanger deux libellés en un seul enregistrement (« Blue » ↔ « Neon ») réussit. → Task 3.
- Supprimer une catégorie d'un cadre publié qui en a une autre : il reste publié. → Task 3.
- Une option supprimée par un autre admin, envoyée depuis la fiche : erreur de validation, rien ne change. → Task 1.
- Deux libellés qui ne diffèrent que par la casse dans une même liste : refusé. → Task 3.
- « Cancel » abandonne le brouillon ; rouvrir la fenêtre montre les valeurs enregistrées. → Task 4.

---

### Task 1: Table des valeurs, migration et back-end des cadres

**Files:**
- Create: `app/Enums/FrameOptionKind.php`, `app/Models/FrameOption.php`, `database/factories/FrameOptionFactory.php`, `database/seeders/FrameOptionSeeder.php`, une migration `create_frame_options_table` (via `make:`)
- Delete: `app/Enums/FrameCategory.php`, `app/Enums/FrameColor.php`, `app/Enums/FrameTheme.php`
- Modify: `app/Models/Frame.php`, `app/Http/Requests/UpdateFrameRequest.php`, `app/Http/Requests/BulkUpdateFramesRequest.php`, `app/Http/Resources/FrameResource.php`, `app/Http/Controllers/Admin/FrameController.php` (index), `database/factories/FrameFactory.php`, `database/seeders/FrameSeeder.php`, `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/FrameTest.php`, `tests/Feature/AdminFramesTest.php`, `tests/Feature/FrameOptionMigrationTest.php` (nouveau)

**Interfaces:**
- Produces:
  - `enum FrameOptionKind: string` (cas des contraintes).
  - `FrameOption` : fillable `kind`, `label`, `hex`, `position` ; cast `kind` ; `scopeOfKind(Builder $query, FrameOptionKind $kind): void` (filtre et tri par `position`).
  - `Frame::color(): BelongsTo`, `Frame::theme(): BelongsTo` (colonnes `color_id`, `theme_id`), `Frame::categories(): BelongsToMany` (table `frame_category`, clés `frame_id` / `frame_option_id`, triée par `position`).
  - `Frame::applyChange(array $change)` : `add_category` / `remove_category` (int), `color` / `theme` (int|null) ; mêmes règles qu'aujourd'hui (régressions seules refusées).
  - Requêtes : `add_category`, `remove_category`, `color`, `theme` sont des ids qui existent dans `frame_options` avec le bon `kind` (`color` / `theme` restent nullables dans la fiche, non nuls en groupé ; exclusivité des actions groupées inchangée).
  - Ressource : `categories: list<int>` (ordre des positions), `color: int|null`, `theme: int|null`.
  - Prop de page `options` (closure) : `{ categories: list<{id, label}>, colors: list<{id, label, hex}>, themes: list<{id, label}> }`, triées par position ; les props `colors` / `themes` disparaissent.
  - `FrameOptionSeeder::DEFAULTS` : les valeurs par défaut des contraintes, par genre ; `DatabaseSeeder` appelle `FrameOptionSeeder` avant `FrameSeeder`.
  - `FrameFactory` : par défaut une catégorie, une couleur et une ambiance prises au hasard dans `FrameOptionSeeder::DEFAULTS` (créées par `firstOrCreate` sur `(kind, label)`) ; états `withCategories(string ...$labels)`, `withColor(string $label)`, `withTheme(string $label)` (même `firstOrCreate`, hex de `DEFAULTS` ou `#999999` hors liste) ; `unclassified()` retire couleur, ambiance **et** catégories.
  - `FrameOptionFactory` : états `category()`, `color()` (hex aléatoire valide), `theme()`.

- [ ] **Step 1: Tests de migration qui échouent** dans `tests/Feature/FrameOptionMigrationTest.php` : sur une base où la migration est revenue en arrière (`$this->artisan('migrate:rollback', ['--path' => <cette migration>])`), insérer un cadre avec `categories = '["wedding","party"]'`, `color = 'sauge'`, `theme = 'boheme'`, rejouer la migration, puis vérifier : 21 options (6/10/5) avec libellés, hex et positions des contraintes ; le cadre pointe vers « Sage green », « Boho & nature » et les catégories « Wedding », « Party » ; les colonnes `categories`, `color`, `theme` n'existent plus. Un second test : `down()` puis `up()` restaure les mêmes valeurs.
- [ ] **Step 2: Mettre à jour `tests/Feature/FrameTest.php` et `tests/Feature/AdminFramesTest.php`** pour les ids : remplacer chaque usage de `FrameCategory` / `FrameColor` / `FrameTheme` par les états de fabrique et des ids d'options ; adapter « sends the colours and themes with the frames » à la prop `options` (`options.colors.1` = `['id' => …, 'label' => 'Sage green', 'hex' => '#8a9b7a']`). Supprimer les tests d'enums (`gives each colour its label and hex`, `labels each theme`). Ajouter `it('refuses an option of another kind or one that no longer exists')` : `color` avec l'id d'une ambiance → erreur sur `color` ; `add_category` avec l'id d'une option supprimée → erreur sur `add_category` ; rien ne change.
- [ ] **Step 3: Lancer** `vendor/bin/sail artisan test --compact --parallel --testsuite=Unit,Feature` → échecs attendus (classes et colonnes absentes).
- [ ] **Step 4: Implémenter** selon les Interfaces et la spec (migration en une seule : table `frame_options`, `frame_category`, `color_id` / `theme_id` `nullOnDelete`, insertion des valeurs par défaut écrites dans la migration, reprise des cadres, suppression des anciennes colonnes ; `down()` inverse, valeurs inconnues → null). Supprimer les trois enums. `FrameController::index` charge `categories` avec les cadres.
- [ ] **Step 5: Lancer** Unit+Feature → tout passe ; Pint. Les tests navigateur sont attendus en échec jusqu'à la Task 2 (le front lit encore l'ancienne forme) : ne pas les lancer.
- [ ] **Step 6: Commit** `refactor(frames): catégories, couleurs et ambiances en table, plus en enums`.

### Task 2: Le front des cadres passe aux identifiants

**Files:**
- Modify: `resources/js/components/frames/types.ts`, `frame-rules.ts`, `use-frame-options.ts`, `frame-ui.tsx` (`CategoryBadges`), `frame-card.tsx`, `frame-sheet.tsx`, `frame-review-row.tsx`, `frame-bulk-bar.tsx`, `frame-filter-menu.tsx`, `resources/js/pages/admin/frames/index.tsx`
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes: prop `options` et forme des cadres de la Task 1 ; états de fabrique `withCategories`, `withColor`, `withTheme`, `unclassified`.
- Produces:
  - Types : `FrameOption = { id: number; label: string }`, `ColorOption = FrameOption & { hex: string }` ; `FrameOptions = { categories: FrameOption[]; colors: ColorOption[]; themes: FrameOption[] }` ; `FrameData.categories: number[]`, `color: number | null`, `theme: number | null` ; `FrameChange` : `add_category?: number`, `remove_category?: number`, `color?: number | null`, `theme?: number | null`. `FrameCategory` (type) et les constantes `CATEGORIES` / `CATEGORY_LABELS` disparaissent.
  - `useFrameOptions(): FrameOptions`.
  - Attributs de test : les options de filtre et de fiche portent désormais l'**id** (`data-category-filter="{id}"`, `data-color-option="{id}"`, …), `all` inchangé ; et en plus `data-option-label="{label}"` pour que les tests les trouvent par libellé.

- [ ] **Step 1: Adapter `tests/Web/AdminFramesTest.php`** : cadres créés avec les nouveaux états ; sélecteurs par libellé (`[data-color-option][data-option-label="Sage green"]`, `[data-category-filter][data-option-label="Wedding"]`, …) au lieu des anciennes valeurs ; mêmes assertions qu'avant.
- [ ] **Step 2: Lancer** `vendor/bin/sail npm run build` puis `tests/Web/AdminFramesTest.php` seul → échecs attendus.
- [ ] **Step 3: Implémenter** : types, règles (`canBePublished`, `warningFor`, `applyChange`, `matchesSearch` par libellés via les options), `CategoryBadges` lit les libellés dans les options, tous les composants lisent `useFrameOptions()`, la page passe `options.categories` au menu Event.
- [ ] **Step 4: Lancer** le build, `tests/Web/AdminFramesTest.php` seul, puis Unit+Feature → tout passe.
- [ ] **Step 5: Commit** `refactor(frames): l'écran des cadres lit les valeurs du serveur`.

### Task 3: Enregistrement d'une liste de valeurs

**Files:**
- Create: `app/Http/Controllers/Admin/FrameOptionController.php`, `app/Http/Requests/UpdateFrameOptionsRequest.php`
- Modify: `app/Models/FrameOption.php`, `routes/web.php` (groupe admin, à côté des routes `frames`)
- Test: `tests/Feature/FrameOptionsTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - Route `PUT admin/frame-options/{kind}` → `FrameOptionController@update`, nom `admin.frame-options.update`, `{kind}` lié à `FrameOptionKind`.
  - `FrameOption::saveList(FrameOptionKind $kind, array $options): int` — `$options` : `list<array{id?: int, label: string, hex?: string}>` dans l'ordre ; dans une transaction ; renvoie le nombre de cadres renvoyés en revue.
  - Flash `frame_options_saved` : `{ kind: string, requeued: int }`, puis redirection vers `admin.frames.index`.
  - Erreurs de validation sous `options.{i}.label`, `options.{i}.hex`, `options.{i}.id`, `options`.

- [ ] **Step 1: Tests qui échouent** dans `tests/Feature/FrameOptionsTest.php` :
  - `it('creates, renames and reorders the values of a kind')` : couleurs existantes A, B ; PUT `[{id: B, label: 'B2', hex}, {label: 'New', hex: '#123abc'}, {id: A, label: 'A', hex}]` → positions B2, New, A ; « New » créée ; A et B gardent leur id.
  - `it('swaps two labels in one save')` : « Blue » ↔ « Neon » sans erreur.
  - `it('sends back to review the published frames that lose their colour or theme')` : un cadre publié et un cadre en revue portent la couleur supprimée → les deux ont `color_id` nul, le publié passe `pending`, le flash vaut `requeued = 1` ; un cadre publié masqué reste masqué.
  - `it('keeps published a frame that still has another category')` : cadre publié avec Wedding + Party, suppression de Party → reste publié ; un autre cadre publié avec Party seule → `pending`.
  - `it('leaves alone published frames that did not carry the deleted value')` : un cadre publié déjà sans couleur (créé `unclassified()` puis publié en base) n'est pas touché quand on supprime une ambiance qu'il ne porte pas.
  - `it('validates the list')` : liste vide → erreur `options` ; libellé vide, 61 caractères → `options.0.label` ; « blue » et « Blue » dans la même liste → erreur sur le second ; hex manquant ou `#12345g` pour une couleur → `options.0.hex` ; hex fourni pour une ambiance → `options.0.hex` ; id d'un autre genre ou inexistant → `options.0.id` ; rien ne change en base.
  - `it('keeps guests out')` : invité redirigé vers `login`.
- [ ] **Step 2: Lancer** `vendor/bin/sail artisan test --compact tests/Feature/FrameOptionsTest.php` → échec.
- [ ] **Step 3: Implémenter** : requête (règles des contraintes ; doublons comparés en minuscules sur toute la liste), `saveList()` (relever les cadres qui portent une valeur à supprimer, supprimer, créer, mettre à jour, positionner, puis passer en `pending` ceux de ces cadres qui sont publiés et ne sont plus publiables), contrôleur, route.
- [ ] **Step 4: Lancer** le fichier, puis Unit+Feature → tout passe ; Pint.
- [ ] **Step 5: Commit** `feat(frames): enregistrement des listes de catégories, couleurs et ambiances`.

### Task 4: Fenêtre « Manage… »

**Files:**
- Create: `resources/js/components/frames/frame-options-dialog.tsx`
- Modify: `resources/js/components/frames/frame-filter-menu.tsx`, `resources/js/components/frames/frame-rules.ts`, `resources/js/pages/admin/frames/index.tsx`
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes: Tasks 2 et 3 (route `admin.frame-options.update`, flash `frame_options_saved`, `useFrameOptions()`).
- Produces:
  - `FrameFilterMenu` : prop optionnelle `onManage?: () => void` ; quand elle est fournie, un séparateur puis l'entrée « Manage… » (`data-manage="{name}"`) terminent le menu.
  - `FrameOptionsDialog({ kind, onClose })` avec `kind: "category" | "color" | "theme" | null` (ouverte tant que `kind` est non nul), sur le modèle de `notion-link-dialog.tsx`.
  - `framesBackToReview(frames: FrameData[], kind, removedIds: number[]): number` dans `frame-rules.ts` : compte les cadres publiés qui portent une valeur retirée et ne seraient plus publiables (pour une catégorie : plus aucune restante).
  - Attributs de test : lignes `data-option-row="{label}"` ; champ libellé `aria-label="Name of {label}"` ; champ hex `aria-label="Hex code"` ; croix `aria-label="Remove {label}"` ; poignée `aria-label="Reorder {label}"` (une ligne sans libellé y prend « new option ») ; bouton d'ajout par son texte ; annonce `data-back-to-review`.

- [ ] **Step 1: Tests navigateur qui échouent** :
  - `it('adds, renames and removes colours from the filter menu')` : ouvrir `[data-filter=color]`, cliquer `[data-manage=color]` ; renommer « Blue » en « Ocean », ajouter une couleur « Mint » avec le hex `#a8e6cf`, supprimer « Neon » porté par un cadre publié → l'annonce dit « 1 frame goes back to review. » ; « Save » → toast « Colours saved, 1 frame back to review » ; le menu Colour liste « Ocean » et « Mint », plus « Neon » ; le cadre est dans l'onglet de revue.
  - `it('reorders themes by dragging')` : glisser la poignée de « Minimalist » au-dessus de « Boho & nature », « Save » → le menu Theme les liste dans le nouvel ordre.
  - `it('discards the draft on cancel')` : renommer une catégorie, « Cancel », rouvrir → le libellé d'origine.
  - `it('shows the validation errors under the row')` : vider un libellé, « Save » → message sous la ligne, la fenêtre reste ouverte.
- [ ] **Step 2: Lancer** le build puis `tests/Web/AdminFramesTest.php` seul → les nouveaux tests échouent.
- [ ] **Step 3: Implémenter** : brouillon local (lignes avec id existant ou clé temporaire), tri par `@dnd-kit/sortable` (pointeur et clavier), pastille cliquable qui ouvre un `<input type="color">` caché lié au hex, envoi par `router.put` (`preserveScroll`, `only: ['frames', 'options']`, `onError` → erreurs par ligne, « Save » désactivé pendant l'envoi), fermeture sur succès ; la page lit le flash `frame_options_saved` et affiche le toast des contraintes ; `onManage` branché sur les trois menus.
- [ ] **Step 4: Lancer** le build, `tests/Web/AdminFramesTest.php` seul, puis Unit+Feature → tout passe.
- [ ] **Step 5: Commit** `feat(frames): fenêtre de gestion des catégories, couleurs et ambiances`.
