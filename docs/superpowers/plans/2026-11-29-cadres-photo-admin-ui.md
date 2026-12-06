# Cadres photo : écran d'administration — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ajouter l'écran admin « Frames » de la maquette, alimenté par les vrais `Frame` (seeder de démo), avec des interactions locales et sans enregistrement.

**Architecture:** `Admin\FrameController@index` rend `admin/frames/index` avec `FrameResource` pour tous les cadres. La page React garde une copie locale des cadres dans `useState` et applique chaque action à cette copie. Les règles (publiable, variantes manquantes, avertissements, association de variante) sont reprises en TypeScript dans `frame-rules.ts`.

**Tech Stack:** Laravel 13, Inertia v2 + React 19, shadcn (`components/ui`), Tailwind v4, Pest 4 (+ plugin navigateur).

**Spec:** `docs/superpowers/specs/2026-11-29-cadres-photo-admin-ui.md`

## Global Constraints

- Commandes via Sail : `vendor/bin/sail artisan test --compact <fichier>`, `vendor/bin/sail bin pint --dirty --format agent`, `vendor/bin/sail npm run build`.
- Fichiers PHP créés via `vendor/bin/sail artisan make:… --no-interaction` (`make:controller Admin/FrameController`, `make:resource FrameResource`, `make:seeder FrameSeeder`, `make:test --pest`).
- Textes de l'interface en anglais, libellés exacts de la spec (catégories, formats, ×1 / ×4, « Canva sync is coming soon »).
- Composants publics ≠ admin : tout ce qui est créé ici vit dans `resources/js/components/frames/` et n'est importé que par la page admin (styles `admin.css`).
- `<Toaster />` (`@/components/ui/sonner`) n'est monté nulle part aujourd'hui : il est monté dans la page frames uniquement, toasts via `toast()` de `sonner`.
- Pas de nouvelle dépendance npm ou composer.
- Tests navigateur : `browserPage(fn () => visit(...))` (voir `tests/Web/AdminContractsTest.php`). Si `public/hot` existe, les tests passent par le serveur de dev : lancer `vendor/bin/sail npm run build` et mettre `public/hot` de côté pendant la passe.
- Vérification TypeScript : `vendor/bin/sail npm exec --yes --package=typescript@5.9.3 -- tsc --noEmit -p .`. Seules les 2 erreurs `ImportMeta` de `app.tsx`, déjà présentes, sont tolérées.

## Review Focus

1. Un cadre sans aucune page (seeder ou future synchro ratée) → la carte, la ligne To review et le tiroir s'affichent avec un aperçu vide, sans erreur JavaScript (test tâche 3).
2. Une recherche avec des accents ou de la casse différente (« boheme » trouve « Bohème champêtre ») (test tâche 3).
3. Associer ×1 à une page dans le tiroir alors qu'une autre page porte déjà ×1 → l'ancienne page repasse à « Ignore », comme côté serveur (test tâche 5).
4. Masquer en lot une sélection puis changer de filtre → la sélection ne s'applique jamais à des cartes non visibles dans le filtre courant au moment de l'action (test tâche 6).
5. Base sans aucun cadre → message vide pour chaque onglet, compteurs à 0, bandeau To review absent (test tâche 1, côté Feature, et tâche 3, côté navigateur).

---

### Task 1: Route, contrôleur, resource et entrée de menu

**Files:**
- Create: `app/Http/Controllers/Admin/FrameController.php`, `app/Http/Resources/FrameResource.php`
- Create: `resources/js/pages/admin/frames/index.tsx` (squelette : `AdminLayout` titre « Frames », description de la maquette en anglais, liste vide)
- Modify: `routes/web.php` (groupe admin : `Route::resource('frames', FrameController::class)->only(['index']);`)
- Modify: `resources/js/components/app-sidebar.tsx` (entrée « Frames », icône lucide `FrameIcon`, après Transfers)
- Test: `tests/Feature/AdminFramesTest.php`

**Interfaces:**
- Produces : props `frames: FrameData[]` + `SidebarData`. `FrameResource::toArray()` renvoie exactement la forme de la spec. `can_be_published` et `missing_variants` sont calculés depuis `$this->pages` (relation chargée), sans requête. `image_url` vaut `null` (pas encore de stockage). Les dates sont en ISO 8601 (`toIso8601String()`).
- Type TS `FrameData` (dans `resources/js/components/frames/types.ts`, réutilisé par toutes les tâches suivantes) : mêmes clés ; `status: "pending" | "published" | "ignored"`, `orientation: "portrait" | "landscape"`, `categories: FrameCategory[]`, `variant: "x1" | "x4" | null`.

- [ ] **Step 1: Write the failing tests**

```php
it('lists every frame with its pages, newest first', function () {
    $older = Frame::factory()->withPages()->published()->create(['created_at' => now()->subDay()]);
    $newer = Frame::factory()->create(['name' => 'Eucalyptus', 'categories' => []]);
    FramePage::factory()->for($newer)->create(['position' => 0, 'photo_slots' => 1]);

    $this->get(route('admin.frames.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/frames/index')
            ->has('frames', 2)
            ->where('frames.0.id', $newer->uuid)
            ->where('frames.0.name', 'Eucalyptus')
            ->where('frames.0.status', 'pending')
            ->where('frames.0.can_be_published', false)
            ->where('frames.0.missing_variants', ['x1', 'x4'])
            ->where('frames.0.pages.0.variant', null)
            ->where('frames.0.pages.0.image_url', null)
            ->where('frames.1.id', $older->uuid)
            ->where('frames.1.can_be_published', true)
            ->where('frames.1.missing_variants', [])
            ->where('frames.1.canva.edit_url', $older->canva_edit_url)
            ->has('frames.1.pages', 2));
});

it('renders an empty library', function () {
    $this->get(route('admin.frames.index'))->assertInertia(fn ($page) => $page->has('frames', 0));
});

it('sends guests to the login page', function () {
    auth()->logout();
    $this->get(route('admin.frames.index'))->assertRedirect(route('login'));
});
```

(`beforeEach` : `actingAs(User::factory()->create())`, comme `AdminContractsTest`. Vérifier le nom de la route de connexion dans `routes/auth.php` avant d'écrire la dernière assertion.)

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/AdminFramesTest.php`
Expected : FAIL (route absente).

- [ ] **Step 3: Implement controller, resource, route, page skeleton, sidebar entry and `types.ts`**

Requête : `Frame::query()->with('pages')->latest()->latest('id')->get()`.

- [ ] **Step 4: Run the tests**

Run: `vendor/bin/sail artisan test --compact tests/Feature/AdminFramesTest.php`
Expected : PASS (3 tests).

- [ ] **Step 5: Pint and commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add app routes resources/js tests/Feature/AdminFramesTest.php
git commit -m "feat(frames): page admin des cadres, route et resource"
```

---

### Task 2: Seeder de démo

**Files:**
- Create: `database/seeders/FrameSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php` (appel `$this->call(FrameSeeder::class)` après l'utilisateur de test, donc hors production)
- Test: `tests/Feature/FrameSeederTest.php`

**Interfaces:**
- Consumes : `FrameFactory`, `FramePageFactory` (PR #213).
- Contenu, copié de la maquette (`FRAMES0` + `q1..q3`) :
  - 14 cadres `published` : Bohème champêtre, Arche dorée, Nuit étoilée, Terracotta, Confettis pop, Trente ans, Petit nuage, Douceur rose, Corporate minimal, Gala noir & or, Sapin & paillettes, Disco, Fleurs séchées, EVJF. Disco et EVJF sont masqués (`hidden_at`).
  - 3 `pending` : Eucalyptus (pages 1/4/0), Néon 18 ans (pages 4/1), Design sans titre (pages 1/1/4, **sans catégorie**).
  - 1 `ignored` : « Copie de test » (une page à 1 emplacement).
- Pour chacun : titre Canva, catégories (mapping maquette → enum : Mariage→wedding, Anniversaire→birthday, Baptême→baptism, Entreprise→corporate, Soirée→party, Fêtes de fin d'année→holidays), orientation et dimensions (paysage 1800×1200), et une page par entrée de `pages` avec `photo_slots`. Variante d'après la règle de la maquette : la première page à 1 emplacement → ×1, la première à 4 → ×4, les autres sans variante.
- Idempotent : `Frame::query()->where('canva_design_id', 'like', 'DAGDEMO%')` supprimé avant de recréer, les ids Canva de démo valant `DAGDEMO` + n° sur 2 chiffres.

- [ ] **Step 1: Write the failing test**

```php
it('seeds the frames of the mockup, and can run twice', function () {
    $this->seed(FrameSeeder::class);
    $this->seed(FrameSeeder::class);

    expect(Frame::where('status', FrameStatus::Published)->count())->toBe(14)
        ->and(Frame::where('status', FrameStatus::Pending)->count())->toBe(3)
        ->and(Frame::where('status', FrameStatus::Ignored)->count())->toBe(1)
        ->and(Frame::visibleToClients()->count())->toBe(12)
        ->and(Frame::firstWhere('name', 'Design sans titre')->categories)->toBeEmpty()
        ->and(Frame::firstWhere('name', 'Eucalyptus')->pages->pluck('variant')->all())
            ->toBe([FrameVariant::Single, FrameVariant::Quad, null]);
});
```

- [ ] **Step 2: Run it to verify it fails**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameSeederTest.php`
Expected : FAIL (classe absente).

- [ ] **Step 3: Write `FrameSeeder` and call it from `DatabaseSeeder`**

- [ ] **Step 4: Run the test**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameSeederTest.php`
Expected : PASS.

- [ ] **Step 5: Pint and commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add database/seeders tests/Feature/FrameSeederTest.php
git commit -m "feat(frames): seeder de démo repris de la maquette"
```

---

### Task 3: Onglet Library (aperçu, cartes, recherche, filtres)

**Files:**
- Create: `resources/js/components/frames/frame-rules.ts`, `frame-preview.tsx`, `frame-card.tsx`
- Modify: `resources/js/pages/admin/frames/index.tsx`
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes : `FrameData` (tâche 1).
- Produces (`frame-rules.ts`) :
  - `CATEGORY_LABELS: Record<FrameCategory, string>` et `CATEGORIES: FrameCategory[]` (ordre de la spec) ;
  - `canBePublished(frame): boolean` et `missingVariants(frame): Variant[]`, mêmes règles que le modèle ;
  - `warningFor(frame): string | null`, avec les textes suivants, dans cet ordre : « No category detected in the Canva title. », « Several 1-photo pages: check which one is the ×1 variant. », « No page mapped. », « No ×4 variant in this design. », « No ×1 variant in this design. » ;
  - `assignVariant(frame, pageId, variant | null): FrameData`, qui libère la page portant déjà la variante ;
  - `matchesSearch(frame, query): boolean`, insensible à la casse et aux accents (`normalize('NFD')` + suppression des diacritiques), sur le nom, le titre Canva et les libellés de catégorie.
- Produces (`frame-preview.tsx`) : `FramePreview({ frame, page, size: "sm" | "md" | "lg", dimmed?: boolean })`. Il affiche l'image si `page.image_url`, sinon le rectangle au ratio `width/height` avec la grille d'emplacements (1 → un, 4 → 2×2, 0 ou null → aucun) et le nom en légende. `page` peut être `undefined` (cadre sans page).
- Page : l'état `frames` est initialisé depuis les props. Onglets shadcn `Tabs`, valeurs `library | review | ignored`, chacun avec son compteur. Bandeau « {n} new Canva design(s) to review » avec un bouton « Review » vers l'onglet. En-tête : texte « Canva · “Cadres photobooth” folder » et bouton « Sync » désactivé, avec l'infobulle « Canva sync is coming soon ». Carte : aperçu de la page ×1 (sinon ×4, sinon la première), nom, puces ×1/×4 (barrées si manquantes), catégories, format, badge « Hidden from clients » ou « New » (publié il y a moins de 7 jours). Message vide : « No frame matches these filters. ».
- Hooks de test : `data-frame-card` sur chaque carte, `data-tab-count="library|review|ignored"` sur les compteurs.

- [ ] **Step 1: Write the failing browser tests**

```php
beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('lists published frames in the library, with tab counts', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertSeeIn('[data-tab-count=library]', '14')
        ->assertSeeIn('[data-tab-count=review]', '3')
        ->assertSeeIn('[data-tab-count=ignored]', '1')
        ->assertSee('3 new Canva designs to review')
        ->assertCount('[data-frame-card]', 14)
        ->assertSee('Hidden from clients')
        ->assertNoJavaScriptErrors();
});

it('filters by category and by an accent-free search', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('Baptism')->assertCount('[data-frame-card]', 2)
        ->click('All')->type('[aria-label="Search frames"]', 'boheme')
        ->assertCount('[data-frame-card]', 1)->assertSee('Bohème champêtre')
        ->type('[aria-label="Search frames"]', 'zzz')->assertSee('No frame matches these filters.')
        ->assertNoJavaScriptErrors();
});

it('shows a frame without pages and an empty library without errors', function () {
    Frame::factory()->published()->create(['name' => 'Sans page']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertSee('Sans page')->assertDontSee('new Canva design')->assertNoJavaScriptErrors();
});
```

(Les sélecteurs exacts des filtres sont au choix du constructeur ; garder `aria-label="Search frames"`.)

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`
Expected : FAIL.

- [ ] **Step 3: Implement `frame-rules.ts`, `FramePreview`, `FrameCard` and the Library tab**

- [ ] **Step 4: Build and run the tests**

Run: `vendor/bin/sail npm run build && vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`
Expected : PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js tests/Web/AdminFramesTest.php
git commit -m "feat(frames): onglet bibliothèque, aperçus et filtres"
```

---

### Task 4: Onglets To review et Ignored

**Files:**
- Create: `resources/js/components/frames/frame-review-row.tsx`
- Modify: `resources/js/pages/admin/frames/index.tsx`
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes : `frame-rules.ts`, `FramePreview` (tâche 3).
- To review : texte d'intro traduit de la maquette ; une ligne par cadre `pending` (`data-review-row`) avec les miniatures de chaque page et « P{n} → ×1 | ×4 | ignored », le titre Canva, « Detected {date relative} · {n} pages · {w} × {h} px », les catégories (ou « No category »), le format, `warningFor`, et les boutons Ignore / Review / Publish. Publish est désactivé (`disabled` + `title` « Add a category and map at least one page ») si `! canBePublished`. Message vide : « All caught up. New designs from the Canva folder will show up here. ».
- Actions locales :
  - Publish → `status = published`, `published_at ??= now`, toast « “{name}” added to the library » ;
  - Ignore → `ignored`, toast « “{name}” ignored » ;
  - Back to review (onglet Ignored, `data-ignored-row`) → `pending`, toast « “{name}” back to review ».
  - Message vide de l'onglet Ignored : « No ignored design. ».
- Review ouvre le tiroir (tâche 5). D'ici là, ce bouton fixe seulement l'id du cadre ouvert dans l'état.

- [ ] **Step 1: Write the failing browser tests**

```php
it('publishes a design from the review tab into the library', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->assertCount('[data-review-row]', 3)
        ->assertSee('No category detected in the Canva title.')
        ->click('[data-review-row]:has-text("Eucalyptus") >> text=Publish')
        ->assertSee('“Eucalyptus” added to the library')
        ->assertSeeIn('[data-tab-count=library]', '15')
        ->assertSeeIn('[data-tab-count=review]', '2')
        ->assertNoJavaScriptErrors();
});

it('keeps Publish disabled for a design without category, and ignores then restores it', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->assertAttribute('[data-review-row]:has-text("Design sans titre") >> text=Publish', 'disabled', '')
        ->click('[data-review-row]:has-text("Design sans titre") >> text=Ignore')
        ->assertSeeIn('[data-tab-count=ignored]', '2')
        ->click('[data-tab-count=ignored]')
        ->click('[data-ignored-row]:has-text("Design sans titre") >> text=Back to review')
        ->assertSeeIn('[data-tab-count=review]', '3')
        ->assertNoJavaScriptErrors();
});
```

(Si les sélecteurs Playwright combinés ne passent pas par `click()` du plugin, utiliser des attributs `data-` par ligne, par exemple `data-review-row="{name}"`, et noter le choix dans le ledger.)

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`
Expected : les 2 nouveaux tests échouent.

- [ ] **Step 3: Implement the two tabs and their local actions**

- [ ] **Step 4: Build and run the tests**

Run: `vendor/bin/sail npm run build && vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`
Expected : PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js tests/Web/AdminFramesTest.php
git commit -m "feat(frames): onglets à traiter et ignorés"
```

---

### Task 5: Tiroir de détail

**Files:**
- Create: `resources/js/components/frames/frame-sheet.tsx`
- Modify: `resources/js/pages/admin/frames/index.tsx` (une carte ou « Review » ouvre le tiroir ; le tiroir reçoit le cadre et un `onChange(frame)`)
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes : `assignVariant`, `canBePublished`, `missingVariants`, `CATEGORY_LABELS`, `FramePreview`.
- `FrameSheet({ frame, open, onOpenChange, onChange, onPublish, onIgnore, onRequeue })`, sur `Sheet` côté droit. Contenu :
  - en-tête : surtitre selon le statut (« New Canva design · to review » / « Library frame » / « Ignored design »), lien « Open in Canva » (`canva.edit_url`, nouvel onglet), champ « Frame name » ;
  - aperçu avec un sélecteur « Variant ×1 / Variant ×4 » limité aux variantes associées ;
  - pour chaque page : miniature, « Page {n} », « {n} photo slot(s) » ou « No photo slot », et trois boutons `aria-pressed` « ×1 », « ×4 », « Ignore » (`data-page-variant="{position}"` sur le groupe) ;
  - avertissement de variantes : « Map at least one page to publish this frame. » s'il n'y en a aucune, sinon « No {v} variant: clients will only see the {autre} variant. » ;
  - catégories en boutons `aria-pressed` ;
  - format Portrait / Landscape, avec « Detected from Canva: portrait|landscape (changed) » ;
  - interrupteur « Visible in the client catalogue » (`aria-pressed`), avec les sous-titres « Clients can see and pick this frame. » / « Only admins can see it. ».
- Pied selon le statut :
  - pending : « Ignore this design », la raison du blocage, « Publish to library » ;
  - published : « Remove from library » (→ ignored) et « Done » ;
  - ignored : « Back to review ».

- [ ] **Step 1: Write the failing browser tests**

```php
it('maps a page to a variant in the detail sheet, freeing the previous one', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->click('[data-review-row]:has-text("Design sans titre") >> text=Review')
        ->assertSee('New Canva design · to review')
        ->assertAttribute('[data-page-variant="0"] >> text=×1', 'aria-pressed', 'true')
        ->click('[data-page-variant="1"] >> text=×1')
        ->assertAttribute('[data-page-variant="1"] >> text=×1', 'aria-pressed', 'true')
        ->assertAttribute('[data-page-variant="0"] >> text=Ignore', 'aria-pressed', 'true')
        ->click('[role=dialog] >> text=Wedding')
        ->click('Publish to library')
        ->assertSeeIn('[data-tab-count=library]', '15')
        ->assertNoJavaScriptErrors();
});

it('renames and hides a library frame from its sheet', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-frame-card]:has-text("Terracotta")')
        ->assertSee('Library frame')
        ->type('[role=dialog] input[aria-label="Frame name"]', 'Terre cuite')
        ->click('[aria-label="Visible in the client catalogue"]')
        ->assertSee('Only admins can see it.')
        ->click('Done')
        ->assertSeeIn('[data-frame-card]:has-text("Terre cuite")', 'Hidden from clients')
        ->assertNoJavaScriptErrors();
});
```

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`
Expected : les 2 nouveaux tests échouent.

- [ ] **Step 3: Implement `FrameSheet` and wire it**

- [ ] **Step 4: Build and run the tests**

Run: `vendor/bin/sail npm run build && vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`
Expected : PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js tests/Web/AdminFramesTest.php
git commit -m "feat(frames): tiroir de détail d'un cadre"
```

---

### Task 6: Sélection et actions groupées

**Files:**
- Create: `resources/js/components/frames/frame-bulk-bar.tsx`
- Modify: `resources/js/components/frames/frame-card.tsx` (case `Checkbox` « Select {name} »), `resources/js/pages/admin/frames/index.tsx`
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- La sélection est un `Set<string>` d'ids, limité aux cadres `published`.
- Les actions s'appliquent à l'**intersection** de la sélection et des cartes affichées par le filtre courant (point 4 du Review Focus).
- Changer d'onglet vide la sélection.
- Bouton « Select all » / « Deselect all » dans la barre de filtres, sur les cartes affichées.
- Barre sticky (`data-bulk-bar`) : « {n} frame(s) selected » ; menu « Categories » (cases à trois états, coché si tous, mixte si certains ; un clic ajoute la catégorie à tous, ou la retire si tous l'ont) ; menu « Format » ; « Show to clients » ; « Hide from clients » ; « Clear ».
- Toasts : « {n} frame(s) hidden from clients », « {n} frame(s) visible in the catalogue ».

- [ ] **Step 1: Write the failing browser test**

```php
it('hides selected frames in bulk, only among the cards on screen', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Select Bohème champêtre"]')
        ->click('[aria-label="Select Petit nuage"]')
        ->assertSeeIn('[data-bulk-bar]', '2 frames selected')
        ->click('Baptism')
        ->click('[data-bulk-bar] >> text=Hide from clients')
        ->assertSee('1 frame hidden from clients')
        ->assertSeeIn('[data-frame-card]:has-text("Petit nuage")', 'Hidden from clients')
        ->click('All')
        ->assertDontSeeIn('[data-frame-card]:has-text("Bohème champêtre")', 'Hidden from clients')
        ->assertNoJavaScriptErrors();
});
```

- [ ] **Step 2: Run it to verify it fails**

Run: `vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`
Expected : le nouveau test échoue.

- [ ] **Step 3: Implement selection and the bulk bar**

- [ ] **Step 4: Build and run the tests**

Run: `vendor/bin/sail npm run build && vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`
Expected : PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js tests/Web/AdminFramesTest.php
git commit -m "feat(frames): sélection multiple et actions groupées"
```

---

### Finalisation

- [ ] `tsc` (commande des Global Constraints) : seules les 2 erreurs `ImportMeta` déjà connues.
- [ ] Suite complète : `vendor/bin/sail php -d memory_limit=1G vendor/bin/pest --compact --testsuite=Unit,Feature`, puis `vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php`. Attendu : tout vert.
- [ ] Pousser `feat/frames-admin-ui` et ouvrir la PR **contre `feat/frames-backend`** (empilée sur #213), titre `feat(frames): écran d'administration des cadres (données de démo)`.
