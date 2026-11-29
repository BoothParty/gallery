# Cadres photo : architecture back-end — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Poser les modèles `Frame` / `FramePage`, leurs enums, migrations et factories, et les règles métier (publication, statuts, visibilité, association page → variante), sans contrôleur ni synchro Canva.

**Architecture:** Deux tables (`frames`, `frame_pages`). Les colonnes Canva vivent sur `frames`, avec `canva_design_id` non nul et unique. Les règles métier sont des méthodes du modèle `Frame`. L'unicité de la variante par cadre est garantie par un index unique MySQL.

**Tech Stack:** Laravel 13, PHP 8.5, MySQL, Pest 4.

**Spec:** `docs/superpowers/specs/2026-11-29-cadres-photo-backend.md`

## Global Constraints

- Toutes les commandes passent par Sail : `vendor/bin/sail artisan …`, `vendor/bin/sail bin pint --dirty --format agent`.
- Tests : `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php`.
- Fichiers créés via `vendor/bin/sail artisan make:… --no-interaction` (`make:enum`, `make:model -mf`, `make:test --pest FrameTest`, `make:class`).
- Pas de nouvelle dépendance. Ni contrôleur, ni route, ni seeder.
- Le style suit `Contract` / `ContractFactory` : PHPDoc en anglais sur la classe et les méthodes, `$fillable` explicite, `casts()` en méthode, `uuid` public via `uniqueIds()`.
- Valeurs des enums (copiées de la spec) :
  - `FrameStatus` : `Pending`=`pending`, `Published`=`published`, `Ignored`=`ignored`
  - `FrameVariant` : `Single`=`x1`, `Quad`=`x4`
  - `FrameOrientation` : `Portrait`=`portrait`, `Landscape`=`landscape`
  - `FrameCategory` : `Wedding`=`wedding`, `Birthday`=`birthday`, `Baptism`=`baptism`, `Corporate`=`corporate`, `Party`=`party`, `Holidays`=`holidays`

## Review Focus

1. Cadre créé sans catégories → `categories` est une collection vide (jamais `null`), et `canBePublished()` vaut false (test tâche 1).
2. `publish()` sur un cadre déjà publié, ou republié après `requeue()` → `published_at` garde sa première valeur (test tâche 2).
3. `hide()` sur un cadre à traiter ou ignoré → il n'apparaît pas pour autant dans `visibleToClients()` après un `show()` tant qu'il n'est pas publié (test tâche 2).
4. `assignVariant()` qui redonne à une page la variante qu'elle porte déjà → aucune violation d'unicité, rien ne change (test tâche 3).
5. `assignVariant()` avec une page d'un autre cadre → exception, aucune page modifiée (test tâche 3).

---

### Task 1: Schéma, enums, modèles et factories

**Files:**
- Create: `app/Enums/FrameStatus.php`, `app/Enums/FrameVariant.php`, `app/Enums/FrameOrientation.php`, `app/Enums/FrameCategory.php`
- Create: `database/migrations/2026_11_29_*_create_frames_table.php`, `database/migrations/2026_11_29_*_create_frame_pages_table.php`
- Create: `app/Models/Frame.php`, `app/Models/FramePage.php`
- Create: `database/factories/FrameFactory.php`, `database/factories/FramePageFactory.php`
- Test: `tests/Feature/FrameTest.php`

**Interfaces:**
- Produces :
  - `Frame` : `pages(): HasMany<FramePage>` (triée par `position`), `uniqueIds(): array` → `['uuid']`. Casts : `status` → `FrameStatus`, `orientation` → `FrameOrientation`, `categories` → `AsEnumCollection::of(FrameCategory::class)`, `hidden_at`, `published_at` et `canva_updated_at` → `datetime`. `$attributes` : `status` = `pending`, `categories` = `'[]'`.
  - `FramePage` : `frame(): BelongsTo<Frame>`, cast `variant` → `FrameVariant` (nullable).
  - `FrameFactory` : cadre à traiter, portrait 1200×1800, une catégorie, colonnes Canva remplies (`canva_design_id` = `'DAG'.Str::random(8)`, unique). États : `published()` (+ `published_at`), `ignored()`, `hidden()`, `landscape()` (1800×1200), `withPages()` (crée la page 0 en `Single` avec 1 emplacement, la page 1 en `Quad` avec 4).
  - `FramePageFactory` : page sans variante. États `single()`, `quad()`.

Schéma : exactement les tableaux de la spec (section « Base »). En plus : `$table->foreignId('frame_id')->constrained()->cascadeOnDelete()`, `unique(['frame_id', 'position'])`, `unique(['frame_id', 'variant'])`.

- [ ] **Step 1: Write the failing tests**

```php
it('gets a public uuid, starts pending and has no categories by default', function () {
    $frame = Frame::create(Arr::except(Frame::factory()->raw(), ['categories', 'status']));

    expect(Str::isUuid($frame->uuid))->toBeTrue()
        ->and($frame->fresh()->status)->toBe(FrameStatus::Pending)
        ->and($frame->fresh()->categories)->toBeEmpty();
});

it('refuses a frame without a Canva design', function () {
    Frame::factory()->create(['canva_design_id' => null]);
})->throws(QueryException::class);

it('refuses two frames for the same Canva design', function () {
    Frame::factory()->create(['canva_design_id' => 'DAGabc']);
    Frame::factory()->create(['canva_design_id' => 'DAGabc']);
})->throws(UniqueConstraintViolationException::class);

it('refuses two pages carrying the same variant on one frame', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->single()->create(['position' => 0]);
    FramePage::factory()->for($frame)->single()->create(['position' => 1]);
})->throws(UniqueConstraintViolationException::class);

it('allows several ignored pages and deletes pages with their frame', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->count(2)->sequence(['position' => 0], ['position' => 1])->create();

    expect($frame->pages)->toHaveCount(2);
    $frame->delete();
    expect(FramePage::count())->toBe(0);
});

it('casts categories to a collection of enums', function () {
    $frame = Frame::factory()->create(['categories' => [FrameCategory::Wedding, FrameCategory::Party]]);

    expect($frame->fresh()->categories->all())->toBe([FrameCategory::Wedding, FrameCategory::Party]);
});
```

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php`
Expected : FAIL (classes absentes).

- [ ] **Step 3: Create the enums, migrations, models and factories**

Utiliser les valeurs des Global Constraints. Chaque enum porte un PHPDoc d'une ou deux phrases (voir `ContractStatus`).

- [ ] **Step 4: Run the tests and migrate**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php`
Expected : PASS (6 tests).

- [ ] **Step 5: Pint and commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add app/Enums app/Models database tests/Feature/FrameTest.php
git commit -m "feat(frames): modèles, enums et migrations des cadres photo"
```

---

### Task 2: Statuts, publication et visibilité

**Files:**
- Create: `app/Exceptions/FrameNotPublishable.php`
- Modify: `app/Models/Frame.php`
- Test: `tests/Feature/FrameTest.php`

**Interfaces:**
- Consumes : `Frame`, `FramePage` et les factories de la tâche 1.
- Produces, sur `Frame` :
  - `canBePublished(): bool` : au moins une catégorie et au moins une page avec une variante non nulle.
  - `missingVariants(): array` (`list<FrameVariant>`, dans l'ordre `Single`, `Quad`).
  - `publish(): void` : lève `FrameNotPublishable` si `! canBePublished()`. Sinon `status` = `Published`, et `published_at` = `now()` seulement s'il est nul. Sauvegarde.
  - `ignore(): void`, `requeue(): void` (→ `Pending`), `hide(): void`, `show(): void` : chacun sauvegarde.
  - `scopeVisibleToClients(Builder $query): void` : `status = published` et `hidden_at` nul.
  - `isHidden(): bool`.
- `FrameNotPublishable extends RuntimeException`, avec une fabrique statique `for(Frame $frame): self` dont le message nomme le cadre.

- [ ] **Step 1: Write the failing tests**

```php
it('publishes a frame with a category and a mapped page', function () {
    $frame = Frame::factory()->withPages()->create();

    $frame->publish();

    expect($frame->fresh()->status)->toBe(FrameStatus::Published)
        ->and($frame->fresh()->published_at)->not->toBeNull();
});

it('refuses to publish without a category', function () {
    Frame::factory()->withPages()->create(['categories' => []])->publish();
})->throws(FrameNotPublishable::class);

it('refuses to publish without a mapped page', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->create(['position' => 0]);

    $frame->publish();
})->throws(FrameNotPublishable::class);

it('keeps the first publication date when published again', function () {
    $frame = Frame::factory()->withPages()->create();
    $this->travelTo('2026-11-01 10:00');
    $frame->publish();
    $this->travelTo('2026-11-20 10:00');
    $frame->requeue();
    $frame->publish();

    expect($frame->fresh()->published_at->toDateString())->toBe('2026-11-01');
});

it('lists the variants without a page', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->single()->create(['position' => 0]);

    expect($frame->missingVariants())->toBe([FrameVariant::Quad])
        ->and(Frame::factory()->withPages()->create()->missingVariants())->toBe([]);
});

it('moves between pending, published and ignored', function () {
    $frame = Frame::factory()->withPages()->create();

    $frame->ignore();
    expect($frame->fresh()->status)->toBe(FrameStatus::Ignored);
    $frame->requeue();
    expect($frame->fresh()->status)->toBe(FrameStatus::Pending);
});

it('shows clients only published frames that are not hidden', function () {
    $visible = Frame::factory()->withPages()->published()->create();
    Frame::factory()->withPages()->published()->hidden()->create();
    Frame::factory()->withPages()->create();
    Frame::factory()->withPages()->ignored()->create();

    expect(Frame::visibleToClients()->pluck('id')->all())->toBe([$visible->id]);
});

it('hides and shows a frame without touching its status', function () {
    $frame = Frame::factory()->withPages()->create();

    $frame->hide();
    expect($frame->fresh()->isHidden())->toBeTrue();
    $frame->show();
    expect($frame->fresh()->isHidden())->toBeFalse()
        ->and(Frame::visibleToClients()->count())->toBe(0);
});
```

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php`
Expected : les nouveaux tests échouent (méthodes absentes) ; ceux de la tâche 1 passent toujours.

- [ ] **Step 3: Implement the methods and the exception**

- [ ] **Step 4: Run the tests**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php`
Expected : PASS.

- [ ] **Step 5: Pint and commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add app tests/Feature/FrameTest.php
git commit -m "feat(frames): règles de publication, statuts et visibilité client"
```

---

### Task 3: Association page → variante

**Files:**
- Modify: `app/Models/Frame.php`
- Test: `tests/Feature/FrameTest.php`

**Interfaces:**
- Consumes : `Frame::pages()`, l'enum `FrameVariant`, `FramePageFactory` avec ses états.
- Produces : `Frame::assignVariant(FramePage $page, ?FrameVariant $variant): void`.
  - Lève `InvalidArgumentException` si `$page->frame_id !== $this->id`.
  - Dans `DB::transaction` : si `$variant` n'est pas nul, met à `null` la variante des autres pages du cadre qui la portent, puis enregistre `$variant` sur `$page`. Libérer avant d'attribuer, sinon l'index unique échoue.

- [ ] **Step 1: Write the failing tests**

```php
it('moves a variant to another page, freeing the previous one', function () {
    $frame = Frame::factory()->create();
    $first = FramePage::factory()->for($frame)->single()->create(['position' => 0]);
    $second = FramePage::factory()->for($frame)->create(['position' => 1]);

    $frame->assignVariant($second, FrameVariant::Single);

    expect($first->fresh()->variant)->toBeNull()
        ->and($second->fresh()->variant)->toBe(FrameVariant::Single);
});

it('ignores a page when given no variant', function () {
    $frame = Frame::factory()->withPages()->create();
    $page = $frame->pages->first();

    $frame->assignVariant($page, null);

    expect($page->fresh()->variant)->toBeNull();
});

it('keeps things as they are when a page gets the variant it already has', function () {
    $frame = Frame::factory()->withPages()->create();
    $page = $frame->pages->first();

    $frame->assignVariant($page, FrameVariant::Single);

    expect($page->fresh()->variant)->toBe(FrameVariant::Single);
});

it('refuses a page from another frame and changes nothing', function () {
    $frame = Frame::factory()->withPages()->create();
    $foreign = Frame::factory()->withPages()->create()->pages->first();

    expect(fn () => $frame->assignVariant($foreign, FrameVariant::Quad))
        ->toThrow(InvalidArgumentException::class)
        ->and($foreign->fresh()->variant)->toBe(FrameVariant::Single);
});
```

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php`
Expected : les 4 nouveaux tests échouent.

- [ ] **Step 3: Implement `assignVariant`**

- [ ] **Step 4: Run the tests**

Run: `vendor/bin/sail artisan test --compact tests/Feature/FrameTest.php`
Expected : PASS.

- [ ] **Step 5: Pint and commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add app/Models/Frame.php tests/Feature/FrameTest.php
git commit -m "feat(frames): association des pages Canva aux variantes ×1 / ×4"
```

---

### Finalisation

- [ ] Lancer la suite complète : `vendor/bin/sail php -d memory_limit=1G vendor/bin/pest --compact --testsuite=Unit,Feature`. Attendu : tout vert.
- [ ] Pousser `feat/frames-backend` et ouvrir la PR vers `main` (titre `feat(frames): architecture back-end des cadres photo`). La description reprend le découpage en PR de la spec.
