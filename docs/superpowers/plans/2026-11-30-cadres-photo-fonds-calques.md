# Cadres photo : fonds et calques — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remplacer « une page = une variante » par quatre emplacements par cadre (fond ×1, fond ×4, calque ×1, calque ×4), au modèle comme à l'écran.

**Architecture:** Quatre clés étrangères nullables sur `frames` vers `frame_pages` (`nullOnDelete`), `frame_pages.variant` supprimée. `Frame::assignPage()` porte la règle ; `FrameResource` envoie `slots` ; `frame-rules.ts` reproduit la règle en état local.

**Tech Stack:** Laravel 13, Pest 4 (+ browser), Inertia React, Tailwind v4, MySQL, Sail.

**Spec:** `docs/superpowers/specs/2026-11-30-cadres-photo-fonds-calques.md`

## Global Constraints

- Toutes les commandes passent par `vendor/bin/sail`. `vendor/bin/sail bin pint --dirty --format agent` après toute modification PHP.
- Colonnes exactes : `x1_background_page_id`, `x4_background_page_id`, `x1_overlay_page_id`, `x4_overlay_page_id` (= `"{$variant->value}_{$layer->value}_page_id"`).
- Enum `App\Enums\FrameLayer` : `Background = 'background'`, `Overlay = 'overlay'`.
- Libellés de l'écran en anglais : « Background », « Overlay ».
- Une page n'est jamais à la fois fond et calque. Un calque sur une variante sans fond est permis.
- Les tests navigateur se lancent avec `/tmp/claude-1000/-home-clement-BoothParty-Dev-boothparty-gallery/1da250e5-68f0-4adc-8e9b-7c1043517f7c/scratchpad/webtest.sh tests/Web/AdminFramesTest.php` (build + `public/hot` mis de côté). Si le script a disparu : `vendor/bin/sail npm run build`, `mv public/hot public/hot.bak`, test, puis restauration.
- Messages de commit en français, terminés par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. Réexport Canva qui supprime une page utilisée dans un emplacement : l'emplacement doit se vider, sans erreur de clé étrangère (test dans la tâche 1).
2. Page qui passe de fond à calque : elle doit quitter tous ses emplacements de fond, ×1 comme ×4 (tests tâches 1 et 2).
3. Clic sur une bascule déjà allumée : vide l'emplacement, sans toucher l'autre variante portée par la même page (tests tâches 1 et 2).
4. Onglet « To review » avec un cadre qui utilise 3 ou 4 pages : les lignes restent alignées (test d'alignement existant, tâche 2).
5. Cadre publié qui n'a plus de fond : invisible aux clients (test tâche 1).

---

### Task 1: Modèle, migration, factories, seeder

**Files:**
- Create: `app/Enums/FrameLayer.php`, migration `database/migrations/2026_11_30_*_add_layer_slots_to_frames_table.php` (via `make:migration`)
- Modify: `app/Models/Frame.php`, `app/Models/FramePage.php`, `app/Exceptions/FrameNotPublishable.php`, `app/Jobs/ExportCanvaFrame.php` (docblock de `store()` seulement), `database/factories/FrameFactory.php`, `database/factories/FramePageFactory.php`, `database/seeders/FrameSeeder.php`
- Test: `tests/Feature/FrameTest.php`, `tests/Feature/FrameSeederTest.php`, `tests/Feature/Jobs/ExportCanvaFrameTest.php`

**Interfaces:**
- Produces :
  - `Frame::slotColumn(FrameLayer $layer, FrameVariant $variant): string` (static)
  - `Frame::assignPage(FrameLayer $layer, FrameVariant $variant, ?FramePage $page): void` (remplace `assignVariant`, supprimée)
  - `Frame::pageIdFor(FrameLayer $layer, FrameVariant $variant): ?int`
  - `canBePublished()`, `missingVariants()`, `scopeVisibleToClients()` fondés sur les fonds
  - `FrameFactory::withPages()` : pages 0 et 1, fond ×1 = page 0, fond ×4 = page 1
  - `FramePageFactory` : plus de `variant`, plus d'états `single()` / `quad()`

- [ ] **Step 1: Réécrire les tests de `FrameTest` touchés**

Supprimer les tests sur `variant` (« refuses two pages carrying the same variant », « moves a variant… », « ignores a page when given no variant », « keeps things as they are… », « writes the variant even when the page model is stale ») et ajouter :

```php
it('puts a page in a slot and moves it from the page that had it', function () {
    $frame = Frame::factory()->create();
    [$first, $second] = FramePage::factory()->for($frame)->count(2)->sequence(['position' => 0], ['position' => 1])->create();

    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $first);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $second);

    expect($frame->fresh()->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($second->id);
});

it('lets one page be the background of both variants', function () {
    $frame = Frame::factory()->create();
    $page = FramePage::factory()->for($frame)->create();

    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $page);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $page);

    expect($frame->fresh())
        ->pageIdFor(FrameLayer::Background, FrameVariant::Single)->toBe($page->id)
        ->pageIdFor(FrameLayer::Background, FrameVariant::Quad)->toBe($page->id)
        ->missingVariants()->toBe([]);
});

it('empties a slot with null, leaving the other variant alone', function () { /* page fond ×1 et ×4, assignPage(Background, Single, null) → ×1 null, ×4 = page */ });

it('takes a page out of the other layer when it changes layer', function () {
    /* page fond ×1 et ×4 ; assignPage(Overlay, Quad, $page) → fonds ×1 et ×4 null, calque ×4 = page */
});

it('allows an overlay on a variant without background', function () { /* assignPage(Overlay, Single, $page) sans fond → calque posé, missingVariants() == [Single, Quad] */ });

it('empties the slots of a deleted page', function () {
    $frame = Frame::factory()->withPages()->create();
    $frame->pages()->where('position', 1)->delete();

    expect($frame->fresh()->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBeNull();
});
```

Adapter les existants : « refuses a page from another frame and changes nothing » (via `assignPage`), « publishes… with a category and a mapped page » → « …and a background », « refuses to publish without a mapped page » → « …without a background » (un cadre avec seulement un calque ne se publie pas), « lists the variants without a page » → « …without a background », « hides from clients a published frame left without a mapped page » → « …without a background » (vider les deux fonds via `assignPage(..., null)`), « allows several ignored pages… » → garder la suppression en cascade des pages avec le cadre.

- [ ] **Step 2: Adapter `ExportCanvaFrameTest` et `FrameSeederTest`**

`maps pages by position on success, keeping variants and dropping extra pages` devient « …keeping slots… » : page 0 fond ×1, page 2 fond ×4, export de 2 URL → fond ×1 = même id de page 0, fond ×4 `null`.

`FrameSeederTest` : remplacer l'assertion sur `pluck('variant')` par
```php
->and(Frame::firstWhere('name', 'Eucalyptus'))
    ->pageIdFor(FrameLayer::Background, FrameVariant::Single)->toBe($eucalyptus->pages[0]->id) // idem ×4 → pages[1]
->and(Frame::firstWhere('name', 'Douceur rose'))
    ->missingVariants()->toBe([]) // une seule page, fond des deux variantes
```
Les comptes (14 / 3 / 1 / visibles 12 / 18) ne changent pas.

- [ ] **Step 3: Lancer, constater l'échec**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php tests/Feature/FrameSeederTest.php tests/Feature/Jobs`
Expected: FAIL (`FrameLayer` introuvable, `assignPage` indéfinie).

- [ ] **Step 4: Migration**

`up()` : sur `frames`, les quatre `foreignId(...)->nullable()->constrained('frame_pages')->nullOnDelete()` ; sur `frame_pages`, `dropUnique(['frame_id', 'variant'])` puis `dropColumn('variant')`. Si MySQL refuse le `dropUnique` (clé étrangère `frame_id` adossée à l'index), ajouter d'abord `$table->index('frame_id')`. `down()` inverse. Lancer `vendor/bin/sail artisan migrate` contre la base locale MySQL et lire la sortie.

Attention aux clés croisées (`frames` → `frame_pages` en `SET NULL`, `frame_pages` → `frames` en `CASCADE`) : supprimer un cadre dont les emplacements sont remplis doit marcher, le seeder le fait à chaque relance. Les tests « …deletes pages with their frame » (avec `withPages()`) et `FrameSeederTest` (double exécution) le vérifient ; si MySQL refuse, `FrameSeeder` vide les emplacements avant de supprimer, et la règle va dans le ledger.

- [ ] **Step 5: Enum, modèle, exception, factories, seeder**

- `FrameLayer` comme dans les contraintes.
- `Frame` : colonnes ajoutées à `$fillable`, méthodes de l'Interfaces block. `assignPage` dans une transaction : refuse une page d'un autre cadre (`InvalidArgumentException`, message actuel), met `slotColumn($layer, $variant)` à `$page?->id`, et si `$page` n'est pas null, met à null les deux colonnes de l'autre couche qui pointent sur `$page->id`. `scopeVisibleToClients` : `where(fn ($q) => $q->whereNotNull('x1_background_page_id')->orWhereNotNull('x4_background_page_id'))`. Supprimer `assignVariant`.
- `FramePage` : retirer `variant` de `$fillable` et des casts.
- `FrameNotPublishable` : « …needs a category and a background page before it is published. »
- Factories : voir Interfaces.
- `FrameSeeder` : la colonne « variante de chaque page » devient le nombre de pages et les emplacements, en positions, par ex. `['pages' => 3, 'x1_background' => 0, 'x4_background' => 1]`. Conversion fidèle de l'existant (×1 → fond ×1, ×4 → fond ×4, `null` → page inutilisée), puis : « Douceur rose » = 1 page, fond ×1 et ×4 ; « Arche dorée » page 2 = calque ×4 ; « Petit nuage » = page 0 fond ×1 et ×4, page 1 calque ×1 et ×4. « Design sans titre » garde page 0 fond ×1, page 1 inutilisée, page 2 fond ×4 (test navigateur de la tâche 2).
- Docblock de `ExportCanvaFrame::store()` : « a page keeps its slots… pages past the design's end go, and their slots are emptied ».

- [ ] **Step 6: Lancer, constater le succès**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php tests/Feature/FrameSeederTest.php tests/Feature/Jobs`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add app database tests/Feature
git commit -m "feat(frames): pages de fond et de calque par variante"
```

### Task 2: Ressource et écran

**Files:**
- Modify: `app/Http/Resources/FrameResource.php`, `resources/js/components/frames/types.ts`, `frame-rules.ts`, `frame-sheet.tsx`, `frame-card.tsx`, `frame-review-row.tsx`, `resources/js/pages/admin/frames/index.tsx` (texte « Map their pages to the ×1 and ×4 variants… »)
- Test: `tests/Feature/AdminFramesTest.php`, `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes : `Frame::pageIdFor`, `FrameLayer`, factories de la tâche 1.
- Produces (TS) :
  - `type FrameLayer = "background" | "overlay"` ; `type FrameSlots = Record<FrameLayer, Record<FrameVariant, number | null>>` ; `FrameData.slots: FrameSlots` ; `FramePageData` sans `variant`.
  - `LAYERS: FrameLayer[]`, `LAYER_LABELS = { background: "Background", overlay: "Overlay" }`.
  - `assignPage(frame, layer, variant, pageId: number | null): FrameData` (même règle que le modèle, puis `withRules`).
  - `rolesOf(frame, pageId): { layer: FrameLayer, variants: FrameVariant[] } | null`.
  - `missingVariants`, `canBePublished`, `coverPage`, `warningFor` (« No background page. » remplace « No page mapped. ») sur les fonds.

- [ ] **Step 1: Tests qui échouent**

`AdminFramesTest` « lists every frame with its pages, newest first » : remplacer `pages.0.variant` par
```php
->where('frames.0.slots', ['background' => ['x1' => null, 'x4' => null], 'overlay' => ['x1' => null, 'x4' => null]])
->where('frames.1.slots.background.x4', $older->pages[1]->id)
->missing('frames.0.pages.0.variant')
```

`tests/Web/AdminFramesTest.php` :
- « maps a page to a variant… » devient `it('sets background pages in the detail sheet, one page serving both variants')` : sur « Design sans titre », `[data-page-layer="0-background"] >> text="×1"` a `aria-pressed=true` ; clic sur `[data-page-layer="0-background"] >> text="×4"` → allumé, et `[data-page-layer="2-background"] >> text="×4"` éteint ; clic sur `[data-page-layer="0-overlay"] >> text="×4"` → `[data-page-layer="0-background"] >> text="×1"` éteint ; puis catégorie, « Publish to library » reste possible après avoir rallumé `0-background ×1`, compte library `15`.
- « shows only the mapped pages of a long design » : construire les pages sans `variant`, puis `assignPage` (page 3 fond ×1 et ×4, page 7 calque ×4) ; attendre `P4 → background ×1 ×4`, `P8 → overlay ×4`, `+13 other pages` ; « Sans variante » inchangé.
- « lines review rows up… » : page 2 fond ×1 via `assignPage`, plus un cadre de 5 pages avec 4 pages utilisées (deux fonds, deux calques) ; les trois `toHaveCount(1)` tiennent.

Run: `vendor/bin/sail artisan test --compact tests/Feature/AdminFramesTest.php` puis le script navigateur.
Expected: FAIL.

- [ ] **Step 2: Ressource**

`FrameResource` : `slots` construit avec `pageIdFor` sur `FrameLayer::cases()` × `FrameVariant::cases()` ; `can_be_published` = catégories non vides et un fond ; `missing_variants` = variantes sans fond ; plus de `variant` dans les pages. Aucune requête en plus (les colonnes sont sur `frames`).

- [ ] **Step 3: Types et règles**

Comme dans l'Interfaces block. `withRules` inchangé dans son rôle.

- [ ] **Step 4: Écran**

- Panneau : chaque carte de page a deux rangées `data-page-layer="{position}-{layer}"` : libellé de couche + boutons `×1` / `×4` (`aria-pressed`), clic = `assignPage(frame, layer, variant, pressed ? null : page.id)`. Carte encadrée si `rolesOf` non null. Indication « One page per variant » → « A background per variant, an overlay if needed ». Sélecteur d'aperçu : variantes ayant un fond, aperçu = page de fond. Avertissement : « Pick a background page to publish this frame. » / « No ×N background: clients will only see the ×M variant. »
- Carte : badge ×1 / ×4 allumé si la variante a un fond.
- Ligne « To review » : pages utilisées (fonds d'abord, puis calques, par position), deux emplacements au plus ; le reste dans « +N other pages ». Légende `P{n} → {background|overlay} ×1 ×4` (variantes portées). La légende ne doit pas changer la hauteur des lignes (test d'alignement).
- `index.tsx` : « Pick their background and overlay pages and add a category before publishing them. »

- [ ] **Step 5: Lancer, constater le succès**

Run: `vendor/bin/sail artisan test --compact tests/Feature` puis le script navigateur sur `tests/Web/AdminFramesTest.php`, puis `vendor/bin/sail npx tsc --noEmit`.
Expected: PASS ; tsc sans erreur nouvelle (les 2 erreurs `ImportMeta` préexistantes restent).

- [ ] **Step 6: Commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add app resources tests
git commit -m "feat(frames): choix des fonds et calques dans l'écran des cadres"
```
