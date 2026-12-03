# Cadres photo : couleur et ambiance — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rattacher à chaque cadre une couleur (avec code hex) et une ambiance, obligatoires pour publier et filtrables dans le back-office.

**Architecture:** Deux colonnes `color` / `theme` sur `frames`, castées en enums `FrameColor` / `FrameTheme` sur le modèle de `FrameCategory`. La page admin reçoit du serveur la liste des valeurs (libellé, hex), pour que la future PR des valeurs dynamiques ne change que la source.

**Tech Stack:** Laravel 13, Inertia v2, React 19, Tailwind v4, Pest 4 (Feature + navigateur).

**Spec:** `docs/superpowers/specs/2026-12-03-cadres-photo-couleur-ambiance.md`

## Global Constraints

- Toutes les commandes passent par Sail. Sail tourne avec `FORWARD_DB_PORT=33060` (le 3306 est pris) ; s'il est arrêté : `FORWARD_DB_PORT=33060 vendor/bin/sail up -d`. Ne jamais arrêter d'autres conteneurs Docker.
- Pas de serveur Vite ; `public/hot` ne doit pas exister. Tests navigateur : `vendor/bin/sail npm run build` puis un seul fichier à la fois, jamais deux suites en parallèle (base de test partagée).
- Valeurs `FrameColor` (valeur → libellé, hex) : `creme` Cream & gold `#d9c49e` · `sauge` Sage green `#8a9b7a` · `rose` Dusty pink `#e2b4ab` · `terracotta` Terracotta `#c0643c` · `bleu` Blue `#7f9fc0` · `blanc` Black & white `#171512` · `nuit` Night & gold `#2b3142` · `sapin` Fir green `#24453a` · `pop` Pop yellow `#f2c94c` · `disco` Neon `#e66bb4`, dans cet ordre.
- Valeurs `FrameTheme` (valeur → libellé) : `boheme` Boho & nature · `elegant` Elegant & classic · `festif` Festive & colourful · `minimal` Minimalist · `nuit` Night & glitter, dans cet ordre.
- Messages : `FrameNotPublishable::for()` → « The frame “{name}” needs a category, a colour, a theme and a background page before it is published. » ; `::toStay()` → « … needs a category, a colour, a theme and a background page to stay in the library. »
- `warningFor()` (TS), dans cet ordre : « No category: pick one before publishing. », « No colour: pick one before publishing. », « No theme: pick one before publishing. », puis les avertissements de fond existants.
- Pint (`vendor/bin/sail bin pint --dirty --format agent`) après toute modification PHP ; PHPDoc plutôt que commentaires en ligne.
- Commits en français, conventionnels, terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Pas de push.

## Review Focus

- Vider la couleur ou l'ambiance d'un cadre **publié** (fiche ou groupé) : refusé avec le message `toStay`, rien n'est modifié. → Task 2.
- Une valeur inconnue (`color: 'violet'`, `theme: 'rock'`) : erreur de validation, rien n'est modifié. → Task 2.
- Un design importé de Canva arrive sans couleur ni ambiance : il reste en revue, avec l'avertissement « No colour… ». → Task 1 (import) et Task 4 (ligne de revue).
- Filtres combinés (événement + couleur + ambiance + recherche) : seuls les cadres qui satisfont tous les filtres restent. → Task 4.
- Deux clics rapides sur deux couleurs dans la fiche : une valeur unique se remplace (pas d'ajout/retrait), donc la requête arrivée en dernier au serveur gagne ; l'écran finit sur ce que le serveur a gardé, à la réponse. Accepté pour un choix unique. → Task 2 (deux PATCH successifs, le second gagne).

---

### Task 1: Enums, colonnes et règle de publication

**Files:**
- Create: `app/Enums/FrameColor.php`, `app/Enums/FrameTheme.php`, une migration `add_color_and_theme_to_frames_table` (via `vendor/bin/sail artisan make:migration`)
- Modify: `app/Models/Frame.php`, `app/Exceptions/FrameNotPublishable.php`, `database/factories/FrameFactory.php`, `database/seeders/FrameSeeder.php`
- Test: `tests/Feature/FrameTest.php`, `tests/Feature/Jobs/SyncCanvaFramesTest.php`, messages dans `tests/Feature/AdminFramesTest.php` et `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Produces: `enum FrameColor: string` avec `label(): string` et `hex(): string` ; `enum FrameTheme: string` avec `label(): string` ; `Frame::$color: ?FrameColor`, `Frame::$theme: ?FrameTheme` (fillable, castés) ; `Frame::canBePublished()` exige catégorie + couleur + ambiance + un fond ; `FrameFactory::unclassified()` (couleur et ambiance nulles).

- [ ] **Step 1: Écrire les tests qui échouent** dans `tests/Feature/FrameTest.php` :
  - `it('gives each colour its label and hex')` : `FrameColor::Sauge->hex()` vaut `'#8a9b7a'`, `FrameColor::Disco->label()` vaut `'Neon'`, `FrameColor::cases()` a 10 valeurs dans l'ordre des contraintes.
  - `it('labels each theme')` : `FrameTheme::Boheme->label()` vaut `'Boho & nature'`, 5 cas.
  - `it('needs a colour and a theme to be published')` : un cadre `withPages()` avec catégorie mais `unclassified()` → `canBePublished()` faux, `publish()` lève `FrameNotPublishable` avec le nouveau message `for` ; avec `color` seule → toujours faux ; avec les deux → vrai.
  - `it('keeps the colour and theme of a published frame')` : cadre publié, `applyChange(['color' => null])` lève le message `toStay`, la couleur en base est inchangée.
- [ ] **Step 2: Lancer** `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php` → échec (classes absentes).
- [ ] **Step 3: Implémenter.** Migration : `string('color')->nullable()->index()` et `string('theme')->nullable()->index()` après `categories`. Enums avec les valeurs des contraintes (cas en TitleCase : `Creme`, `Sauge`, `Rose`, `Terracotta`, `Bleu`, `Blanc`, `Nuit`, `Sapin`, `Pop`, `Disco` ; `Boheme`, `Elegant`, `Festif`, `Minimal`, `Nuit`). Modèle : fillable + casts ; `canBePublished()` ajoute `$this->color !== null && $this->theme !== null` ; `applyChange()` applique `color` / `theme` quand la clé est présente (`array_key_exists`, null permis), avant `ensureStillPublishable()`. Messages des deux fabriques de l'exception. Fabrique : `color` et `theme` au hasard dans `definition()`, état `unclassified()`. Seeder : une couleur et une ambiance par cadre, choisies pour aller avec chaque nom.
- [ ] **Step 4: Synchro.** Dans `SyncCanvaFramesTest`, l'import existant vérifie en plus `$first->color` et `$first->theme` nuls (le modèle n'a pas de valeur par défaut pour eux : rien à changer dans le job).
- [ ] **Step 5: Mettre à jour les messages** attendus dans `tests/Feature/AdminFramesTest.php` (lignes ~249, ~305) et `tests/Web/AdminFramesTest.php` (~300 : `'needs a category, a colour, a theme and a background page'`). Les tests qui créent un cadre censé ne pas être publiable « faute de catégorie » restent valables.
- [ ] **Step 6: Lancer** `vendor/bin/sail artisan test --compact --parallel --testsuite=Unit,Feature` → tout passe. Pint.
- [ ] **Step 7: Commit** `feat(frames): couleur et ambiance des cadres, requises pour publier`.

### Task 2: Modification depuis la fiche, le groupé et l'écran

**Files:**
- Modify: `app/Http/Requests/UpdateFrameRequest.php`, `app/Http/Requests/BulkUpdateFramesRequest.php`, `app/Http/Resources/FrameResource.php`, `app/Http/Controllers/Admin/FrameController.php` (index)
- Test: `tests/Feature/AdminFramesTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: `PATCH admin.frames.update` accepte `color` / `theme` (`sometimes`, `nullable`, enum) ; `PATCH admin.frames.bulk-update` accepte `color` / `theme` (une seule action par requête, comme les autres ; non nullables en groupé) ; chaque cadre envoyé a `color: string|null` et `theme: string|null` ; la page reçoit les props `colors: list<{value: string, label: string, hex: string}>` et `themes: list<{value: string, label: string}>`, dans l'ordre des enums, en closures comme les autres props.

- [ ] **Step 1: Tests qui échouent** dans `tests/Feature/AdminFramesTest.php` :
  - `it('sends the colours and themes with the frames')` : la page a `colors.1` = `['value' => 'sauge', 'label' => 'Sage green', 'hex' => '#8a9b7a']`, 10 couleurs, `themes.0` = `['value' => 'boheme', 'label' => 'Boho & nature']`, et `frames.0.color` / `frames.0.theme` valent ceux du cadre.
  - `it('sets the colour and theme of a frame, the last one sent winning')` : PATCH `color=sauge` puis `color=disco` → `disco` ; PATCH `theme=boheme` → `boheme` ; PATCH `color=null` sur un cadre en revue → null.
  - `it('refuses an unknown colour or theme')` : `color=violet` → erreur sur `color`, `theme=rock` → erreur sur `theme`, rien ne change.
  - `it('refuses to clear the colour or theme of a published frame')` : PATCH `color=null` et `theme=null` → erreurs `frame` avec le message `toStay`, valeurs inchangées.
  - `it('changes the colour or theme of the selected frames')` : groupé `color=rose` puis `theme=minimal` sur deux cadres → les deux mis à jour, un troisième non sélectionné intact ; `color` avec `hidden` dans la même requête → erreur.
- [ ] **Step 2: Lancer** `vendor/bin/sail artisan test --compact tests/Feature/AdminFramesTest.php` → échec.
- [ ] **Step 3: Implémenter.** Règles : `'color' => ['sometimes', 'nullable', Rule::enum(FrameColor::class)]`, idem `theme`. Groupé : ajouter `color` et `theme` à la chaîne `required_without_all` / `prohibits` existante pour que chaque requête porte exactement une action. `bulkUpdate` passe déjà par `applyChange()` : vérifier que `validated()` transmet `color` / `theme`. Ressource : `'color' => $this->color?->value`, `'theme' => $this->theme?->value`. Index : props `colors` et `themes` construites depuis `FrameColor::cases()` / `FrameTheme::cases()`.
- [ ] **Step 4: Lancer** les tests Feature → tout passe. Pint.
- [ ] **Step 5: Commit** `feat(frames): couleur et ambiance modifiables depuis l'écran des cadres`.

### Task 3: Règles et types côté TypeScript

**Files:**
- Modify: `resources/js/components/frames/types.ts`, `resources/js/components/frames/frame-rules.ts`

**Interfaces:**
- Consumes: forme des props de Task 2.
- Produces: `FrameData.color: string | null`, `FrameData.theme: string | null` ; `FrameChange` gagne `color?: string | null` et `theme?: string | null` (le spread de `applyChange()` les applique déjà, vérifier) ; `type ColorOption = { value: string; label: string; hex: string }` et `type ThemeOption = { value: string; label: string }` exportés de `types.ts` ; `canBePublished()` exige `color` et `theme` non nuls ; `warningFor()` renvoie les messages des contraintes dans l'ordre. Les valeurs restent des `string` (elles deviendront dynamiques), pas une union.

- [ ] **Step 1: Implémenter** les types et les deux règles.
- [ ] **Step 2: Vérifier** `vendor/bin/sail npm run build` → build sans erreur.
- [ ] **Step 3: Commit** avec Task 4 (pas de test isolé : il n'y a pas d'outil de test unitaire front ; les règles sont couvertes par les tests navigateur de Task 4).

### Task 4: Fiche, bibliothèque, cartes, revue et groupé

**Files:**
- Create: `resources/js/components/frames/frame-color-swatch.tsx` (pastille ronde : `hex`, taille, libellé accessible ; anneau si active)
- Modify: `resources/js/components/frames/frame-sheet.tsx`, `resources/js/pages/admin/frames/index.tsx`, `resources/js/components/frames/frame-card.tsx`, `resources/js/components/frames/frame-review-row.tsx`, `resources/js/components/frames/frame-bulk-bar.tsx`, `resources/js/components/frames/frame-ui.tsx` (si un helper partagé s'impose)
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes: Tasks 2 et 3. Les options arrivent par `usePage<{ colors: ColorOption[]; themes: ThemeOption[] }>().props`.
- Produces: attributs de test stables : `data-color-option="{value}"` et `data-theme-option="{value}"` dans la fiche (avec `aria-pressed`), `data-color-filter="{value}"` et `data-theme-filter="{value}"` dans la bibliothèque, `data-frame-color="{value}"` sur la pastille d'une carte.

- [ ] **Step 1: Tests navigateur qui échouent** dans `tests/Web/AdminFramesTest.php` :
  - `it('picks one colour and one theme in the sheet')` : ouvrir un cadre en revue `unclassified()`, la ligne affiche « No colour: pick one before publishing. » ; cliquer `[data-color-option=sauge]` puis `[data-color-option=disco]` → seul `disco` a `aria-pressed=true` ; cliquer `[data-theme-option=festif]` ; après rechargement, le cadre a `disco` / `festif` en base.
  - `it('filters the library by colour and theme')` : trois cadres publiés (`sauge`/`boheme`, `sauge`/`festif`, `rose`/`boheme`) ; `[data-color-filter=sauge]` → deux cartes ; plus `[data-theme-filter=festif]` → une carte ; avec un filtre d'événement qui exclut celle-ci → aucune carte et l'état vide.
  - `it('shows the colour of each frame on its card')` : la carte a `[data-frame-color=sauge]`.
  - `it('sets the colour of the selected frames')` : sélectionner deux cartes, choisir « Sage green » dans le menu couleur de la barre groupée → les deux en base.
- [ ] **Step 2: Lancer** `vendor/bin/sail npm run build` puis `vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php` → les nouveaux tests échouent.
- [ ] **Step 3: Fiche.** Sous les types d'événement : une rangée de pastilles (une par `ColorOption`, `title` = libellé) et des pilules d'ambiance (`pill()`), chacune à sélection unique ; un clic sur la valeur active ne fait rien (vider n'est pas proposé dans l'UI). `onChange({ color })` / `onChange({ theme })`. Le texte d'aide du pied (« Pick at least one category. ») suit les mêmes manques que `warningFor` : « Pick a colour. », « Pick a theme. ».
- [ ] **Step 4: Bibliothèque.** États `color` et `theme` (`string | "all"`) à côté de `category` ; filtres de pastilles et de pilules avec une option « All » ; le filtre `shown` les combine avec l'événement, le format et la recherche. Carte : pastille de couleur et libellé d'ambiance à côté de `CategoryBadges`. Ligne de revue : l'avertissement vient déjà de `warningFor`.
- [ ] **Step 5: Groupé.** Deux menus dans `frame-bulk-bar.tsx`, « Colour » et « Theme », sur le modèle du menu de catégories ; chaque choix appelle `updateSelected({ color })` / `updateSelected({ theme })` avec la mise à jour optimiste `applyChange`.
- [ ] **Step 6: Lancer** `vendor/bin/sail npm run build`, puis `tests/Web/AdminFramesTest.php` seul → tout passe ; puis Unit+Feature.
- [ ] **Step 7: Commit** `feat(frames): couleur et ambiance dans la fiche, les filtres et les actions groupées`.
