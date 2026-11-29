# Liaison d'un modèle à une fiche Notion — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Lier n'importe quel modèle à une fiche Notion via une table polymorphe et un trait, brancher les transferts avec un sélecteur repris de la maquette, et remplacer `source_key` / `source_event_id` par ce lien.

**Architecture:** Table `notion_links` (morph) + trait `HasNotionPage` sur `Party`. Un service `NotionPages` interroge la base Notion déjà configurée (SDK `mariosimao/notion-sdk-php`). Deux routes admin (recherche JSON, liaison d'un transfert) alimentent un composant React `NotionPagePicker`. `PartySource` gagne `link()` / `importedParties()` pour que l'import groupé passe par la même brique.

**Tech Stack:** Laravel 13, PHP 8.5, Pest 4 (+ plugin navigateur), Inertia v2 + React 19, shadcn (`components/ui`), Tailwind v4.

**Spec:** `docs/superpowers/specs/2026-11-27-liaison-fiche-notion.md`

## Global Constraints

- Toutes les commandes passent par Sail : `vendor/bin/sail artisan test --compact --filter=…`, `vendor/bin/sail bin pint --dirty --format agent`, `vendor/bin/sail npm run build`.
- Prérequis worktree : `vendor/` et `node_modules/` sont absents de ce worktree ; les installer (ou demander à l'utilisateur comment il lance Sail ici) avant la tâche 1.
- Fichiers créés via `vendor/bin/sail artisan make:… --no-interaction` (migration, modèle, contrôleur, request, test `--pest`).
- Textes de l'admin en anglais : « Link a Notion page… », « Open in Notion », « Save », « Save without page », « Notion is unreachable », « No page matches. ».
- Pas de morph map (le projet n'en a pas) : `notionable_type` = nom de classe.
- Pas de nouvelle dépendance.
- Sans `services.notion.token` : puce masquée, routes Notion en 404.
- Recherche : 10 résultats max ; requête vide = date ≤ aujourd'hui, tri date décroissante ; requête non vide = titre contient, pas de filtre de date, tri date décroissante ; aucun filtre de statut.
- URL reconstruite pour les liens migrés : `https://www.notion.so/` + id sans tirets.

## Review Focus

1. Notion injoignable pendant la recherche → 503 JSON, le sélecteur affiche « Notion is unreachable » au lieu de planter (test tâche 3).
2. `page_id` inconnu ou supprimé côté Notion à l'enregistrement → erreur de validation sur `page_id`, lien existant inchangé (test tâche 3).
3. Frappe rapide dans la recherche → une réponse ancienne n'écrase pas une plus récente (AbortController, vérifié au parcours navigateur tâche 5).
4. Suppression d'un transfert → plus de ligne `notion_links` orpheline (test tâche 1).
5. Page Notion sans titre → titre de repli `Untitled`, jamais une colonne `title` vide (test tâche 2).

---

### Task 1: Table, modèle et trait

**Files:**
- Create: `database/migrations/2026_11_27_100000_create_notion_links_table.php`
- Create: `app/Models/NotionLink.php`
- Create: `app/Models/Concerns/HasNotionPage.php`
- Create: `app/Services/Notion/NotionPage.php`
- Modify: `app/Models/Party.php` (ajout `use HasNotionPage;`)
- Test: `tests/Feature/Notion/HasNotionPageTest.php`

**Interfaces:**
- Produces:
  - `final readonly class App\Services\Notion\NotionPage { __construct(string $id, string $title, string $url, ?CarbonImmutable $date = null, ?string $status = null); toArray(): array{id: string, title: string, url: string, date: string|null, status: string|null} }` (`date` en `Y-m-d`).
  - `App\Models\NotionLink` : colonnes `page_id`, `title`, `url` ; `notionable(): MorphTo` ; `toNotionPage(): NotionPage` (sans date ni statut).
  - Trait `App\Models\Concerns\HasNotionPage` : `notionLink(): MorphOne` ; `linkNotionPage(NotionPage $page): NotionLink` (crée ou remplace) ; `unlinkNotionPage(): void` ; `bootHasNotionPage()` supprime le lien sur `deleted`.

- [ ] **Step 1: Écrire les tests**

```php
it('links a model to a notion page', function () {
    $transfer = Party::factory()->transfer()->create();
    $transfer->linkNotionPage(new NotionPage('page-1', 'Mariage Pinel', 'https://www.notion.so/page1'));
    expect($transfer->notionLink->only('page_id', 'title', 'url'))
        ->toBe(['page_id' => 'page-1', 'title' => 'Mariage Pinel', 'url' => 'https://www.notion.so/page1']);
});

it('replaces the previous page instead of adding a second link', function () {
    // link page-1 then page-2 → NotionLink::count() === 1, page_id === 'page-2'
});

it('unlinks the page', function () {
    // link then unlinkNotionPage() → $transfer->fresh()->notionLink === null, NotionLink::count() === 0
});

it('lets two models share the same page', function () {
    // two transfers linked to 'page-1' → NotionLink::where('page_id', 'page-1')->count() === 2
});

it('drops the link when the model is deleted', function () {
    // link then $transfer->delete() → NotionLink::count() === 0
});
```

- [ ] **Step 2: Lancer — échec attendu**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Notion/HasNotionPageTest.php`
Expected: FAIL (classe `NotionPage` introuvable)

- [ ] **Step 3: Implémenter**

Migration : `id`, `morphs('notionable')`, `unique(['notionable_type', 'notionable_id'])`, `string('page_id')->index()`, `string('title')`, `string('url')`, `timestamps()`. `linkNotionPage` = `$this->notionLink()->updateOrCreate([], [...])`.

- [ ] **Step 4: Relancer — succès attendu**, puis `vendor/bin/sail bin pint --dirty --format agent`

- [ ] **Step 5: Commit** — `feat(notion): table notion_links et trait HasNotionPage`

---

### Task 2: Service `NotionPages`

**Files:**
- Create: `app/Services/Notion/NotionPages.php`
- Create: `tests/Fixtures/notion/page.json` (réponse `GET /pages/{id}`, une ligne de la base avec `Name`, `Date`, `Status`, `url`)
- Create: `tests/Fixtures/notion/query-untitled.json` (une page dont `Name` est vide)
- Test: `tests/Feature/Notion/NotionPagesTest.php`

**Interfaces:**
- Consumes: `NotionPage` (tâche 1).
- Produces: `App\Services\Notion\NotionPages { __construct(Notion $notion); search(string $query): list<NotionPage>; find(string $pageId): NotionPage }`. Les deux laissent remonter `Notion\Exceptions\ApiException` (et les erreurs Guzzle) à l'appelant. `find` lève `ApiException` si la page n'appartient pas à la base configurée (`$page->parent` ≠ `services.notion.database_id`).

Lit `services.notion.database_id` et `services.notion.properties.{name,date,status}`, comme `NotionPartySource`. Statut : `Notion\Pages\Properties\Status` → nom de l'option. Titre vide → `Untitled`.

- [ ] **Step 1: Écrire les tests** (même couture que `tests/Feature/PartySources/NotionPartySourceTest.php` : `MockHandler` + `Middleware::history`, fixtures `database`, `query-page-1`, `page`, `query-untitled`)

```php
it('searches the pages whose title contains the query', function () {
    // responses: database, query-page-1 ; search('Pinel')
    // request body filter contains ['property' => 'Name', 'rich_text' => ['contains' => 'Pinel']]
    // no Date filter ; sorts == [['property' => 'Date', 'direction' => 'descending']] ; page_size == 10
    // result[0] instanceof NotionPage with title, url, date, status from the fixture
});

it('lists the past pages first when the query is empty', function () {
    // search('') → filter on Date on_or_before today (Y-m-d), sort Date descending, page_size 10
});

it('falls back to Untitled for a page without title', function () {
    // query-untitled → title === 'Untitled'
});

it('finds a page of the configured database', function () {
    // responses: page → find('…') returns NotionPage with the fixture values
});

it('refuses a page from another database', function () {
    // page fixture with a different parent database id → throws ApiException
});
```

- [ ] **Step 2: Lancer — échec attendu**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Notion/NotionPagesTest.php`

- [ ] **Step 3: Implémenter** — `TextFilter::property($name)->contains($query)` (le SDK l'envoie en `rich_text`, accepté par Notion pour une propriété titre), `DateFilter::property($date)->onOrBefore(today)`, `Sort::property($date)->descending()`, `changePageSize(10)`.

- [ ] **Step 4: Relancer — succès attendu**, puis Pint.

- [ ] **Step 5: Commit** — `feat(notion): service de recherche des fiches Notion`

---

### Task 3: Routes admin et props de la liste des transferts

**Files:**
- Create: `app/Http/Controllers/Admin/NotionPageSearchController.php` (invocable)
- Create: `app/Http/Controllers/Admin/TransferNotionPageController.php` (`update`)
- Create: `app/Http/Requests/UpdateNotionPageRequest.php`
- Modify: `routes/web.php` (groupe `admin`, lignes ~88-98)
- Modify: `app/Http/Controllers/Admin/TransferController.php` (`index`)
- Test: `tests/Feature/AdminTransferNotionPageTest.php`

**Interfaces:**
- Consumes: `NotionPages::search/find`, `HasNotionPage::linkNotionPage/unlinkNotionPage`, `NotionLink::toNotionPage`.
- Produces:
  - `GET admin/notion/pages?search=` → nom `admin.notion.pages`, JSON `list<NotionPage::toArray()>` ; 503 `{"message": "Notion is unreachable"}` sur exception ; 404 sans jeton.
  - `PUT admin/transfers/{transfer}/notion-page` → nom `admin.transfers.notion-page`, corps `{ page_id: string|null }` ; redirige vers `admin.transfers.index` ; 404 si non-transfert ou sans jeton ; page introuvable → erreur de validation `page_id` « This Notion page could not be found. ».
  - Props de `admin/transfers/index` : chaque ligne gagne `notion_page: NotionPage::toArray()|null` (via `notionLink`, chargé en eager) ; prop de page `notion_enabled: bool` (`filled(config('services.notion.token'))`).

Règle de `UpdateNotionPageRequest` : `page_id` → `present`, `nullable`, `string`, `max:64`.

- [ ] **Step 1: Écrire les tests** (`config()->set('services.notion.token', 'secret_test')` dans `beforeEach` ; `NotionPages` simulé avec `$this->mock(NotionPages::class, …)`)

```php
it('searches the notion pages as json', function () {
    // mock search('Pinel') → [new NotionPage('p1', 'Mariage Pinel', 'https://…', CarbonImmutable::parse('2026-10-10'), 'Livrée')]
    // getJson(route('admin.notion.pages', ['search' => 'Pinel']))
    //   ->assertOk()->assertExactJson([['id' => 'p1', 'title' => 'Mariage Pinel', 'url' => 'https://…', 'date' => '2026-10-10', 'status' => 'Livrée']])
});

it('answers 503 when notion is unreachable', function () {
    // mock search throws ApiException → assertStatus(503)->assertJson(['message' => 'Notion is unreachable'])
});

it('hides the notion routes without a token', function () {
    // token null → search 404, put 404
});

it('links a transfer to the page found in notion', function () {
    // mock find('p1') → NotionPage ; put(route('admin.transfers.notion-page', $transfer), ['page_id' => 'p1'])
    //   ->assertRedirect(route('admin.transfers.index')) ; $transfer->notionLink->title === 'Mariage Pinel'
});

it('unlinks a transfer', function () {
    // linked transfer ; put with ['page_id' => null] → notionLink null
});

it('keeps the current link when the page cannot be found', function () {
    // linked to 'old' ; mock find throws ApiException ; put 'p1' → assertSessionHasErrors('page_id') ; page_id still 'old'
});

it('refuses to link a party that is not a transfer', function () {
    // Party::factory()->create() → put → assertNotFound()
});

it('exposes the linked page on each transfer row', function () {
    // linked transfer ; get index → assertInertia: rows.0.notion_page.title, notion_enabled true
});
```

- [ ] **Step 2: Lancer — échec attendu** — `vendor/bin/sail artisan test --compact tests/Feature/AdminTransferNotionPageTest.php`

- [ ] **Step 3: Implémenter** contrôleurs, request, routes, props.

- [ ] **Step 4: Relancer — succès attendu** + `tests/Feature/AdminTransfers*` existants, puis Pint.

- [ ] **Step 5: Commit** — `feat(notion): routes de recherche et de liaison d'un transfert`

---

### Task 4: Sources de soirées et suppression de `source_key` / `source_event_id`

**Files:**
- Create: `database/migrations/2026_11_27_100100_move_notion_sources_to_notion_links.php`
- Modify: `app/Services/PartySources/PartySource.php`, `PartySourceEvent.php`, `NotionPartySource.php`, `StubPartySource.php`, `PartySourceManager.php`
- Modify: `app/Http/Controllers/Admin/PartyController.php` (`bulkStore`, lignes ~78-93)
- Modify: `app/Models/Party.php` (retrait de `source_key`, `source_event_id` du `$fillable`)
- Modify: `app/Console/Commands/Party/ImportLegacyData.php` (`importParty`, `SOURCE_KEY` supprimée)
- Modify: `database/factories/PartyFactory.php` si elle référence les colonnes
- Test: `tests/Feature/AdminPartiesBulkCreateTest.php`, `tests/Feature/PartySourceManagerTest.php` (et sa `FakePartySource`), `tests/Feature/PartySources/NotionPartySourceTest.php`, `tests/Feature/Console/ImportLegacyDataTest.php`, `tests/Feature/Notion/MoveNotionSourcesMigrationTest.php`

**Interfaces:**
- Consumes: `HasNotionPage::linkNotionPage`, `NotionPage`, `NotionLink`.
- Produces:
  - `PartySource::link(Party $party, string $eventId, string $name, ?string $url): void` — `$eventId` sans préfixe. Notion : `linkNotionPage(new NotionPage($eventId, $name, $url ?? <url reconstruite>))` ; stub : rien.
  - `PartySource::importedParties(array $eventIds): array<string, string>` — ids sans préfixe ⇒ `Party::name`. Notion : `NotionLink` dont `page_id` ∈ ids, `whereHasMorph('notionable', [Party::class], kind = PartyKind::Event)`, la plus récente par page ; stub : `[]`.
  - `PartySourceEvent` gagne `?string $url = null` ; `toArray()` gagne `url`. Notion passe `$page->url`.
  - `PartySourceManager::linkImportedParty(Party $party, string $sourceEventId): void` — `$sourceEventId` au format `clé:id` ; lit l'événement **uniquement** dans `Cache::get(self::CACHE_KEY, [])` (aucun appel réseau) ; source ou événement absent → `Log::warning('Imported party left unlinked', [...])` et rien d'autre.
  - `markImportedEvents` : regroupe les événements par `source_key`, appelle `importedParties` (ids sans préfixe) de chaque source configurée, remet le préfixe.

- [ ] **Step 1: Adapter les tests existants et en ajouter**

```php
// AdminPartiesBulkCreateTest — remplace « keeps track of the source event… » et « leaves the source columns empty… »
it('links each party created from a notion event to its page', function () {
    // config party.sources = ['notion' => FakeNotionSource::class] (link() réel via le trait, events() en dur)
    // Cache seeded with event ['id' => 'notion:page-1', 'name' => 'Mariage Pinel', 'url' => 'https://www.notion.so/page1', 'source_key' => 'notion', …]
    // post bulk [['name' => 'mariage-pinel', 'source_event_id' => 'notion:page-1']]
    // Party::firstWhere('name', 'mariage-pinel')->notionLink->page_id === 'page-1'
});

it('creates the party unlinked when the event left the cache', function () {
    // empty cache → party created, notionLink null, Log::warning called once
});

// PartySourceManagerTest — « flags the events already imported as a party » réécrit : event party linked to page-1 → already_imported true + party_name
it('ignores the transfers linked to an event page', function () {
    // only a transfer linked to page-1 → already_imported false
});

// ImportLegacyDataTest — Party::where('name', 'retro-night')->sole(), plus d'assertion source_event_id ; le test de relance (idempotence) reste vert

// MoveNotionSourcesMigrationTest
it('moves the notion source of the parties to notion links', function () {
    // run the migration's up() on a table state with a party source_key 'notion', source_event_id 'notion:aaaa-bbbb'
    // → notion_links row: page_id 'aaaa-bbbb', url 'https://www.notion.so/aaaabbbb', title = display_name ?? name
    // → columns source_key / source_event_id gone (Schema::hasColumn false)
});
```

Pour le test de migration : `$this->artisan('migrate:rollback', ['--step' => 1])`, insérer la ligne avec `DB::table('parties')`, puis `$this->artisan('migrate')`.

- [ ] **Step 2: Lancer — échecs attendus** — `vendor/bin/sail artisan test --compact --filter='AdminPartiesBulkCreate|PartySourceManager|NotionPartySource|ImportLegacyData|MoveNotionSources'`

- [ ] **Step 3: Implémenter** — migration de données (`DB::table`, `notionable_type` = `'App\Models\Party'`, puis `dropIndex(['source_key', 'source_event_id'])` et `dropColumn` ; `down()` recrée les colonnes et l'index comme `2026_08_04_175350_add_source_columns_to_parties_table.php`), interface, sources, manager, `bulkStore` (appelle `linkImportedParty` après chaque `create`, dans la transaction), commande legacy (`Party::firstOrNew(['name' => $legacyParty->name])`).

- [ ] **Step 4: Relancer — succès attendu**, puis `grep -rn "source_key\|source_event_id" app database/factories tests resources/js` ne doit plus renvoyer que `bulk-create-dialog.tsx` (le champ envoyé, inchangé), `BulkStorePartiesRequest` et la migration d'origine. Pint.

- [ ] **Step 5: Commit** — `refactor(parties): le lien Notion des soirées importées passe par notion_links`

---

### Task 5: Composant `NotionPagePicker` et intégration à la liste des transferts

**Files:**
- Create: `resources/js/components/notion-page-picker.tsx`
- Modify: `resources/js/pages/admin/transfers/index.tsx`
- Test: `tests/Web/AdminTransfersTest.php`

**Interfaces:**
- Consumes: `admin.notion.pages`, `admin.transfers.notion-page`, props `rows[].notion_page`, `notion_enabled` (tâche 3).
- Produces:

```ts
export type NotionPage = { id: string; title: string; url: string; date: string | null; status: string | null }
export function NotionPagePicker(props: { value: NotionPage | null; onChange: (page: NotionPage | null) => void }): JSX.Element
```

Comportement (maquette, page « Backoffice admin ») :
- replié : bouton pleine largeur « Link a Notion page… » + chevron ;
- recherche : `<label>` masqué « Search a Notion page », champ autofocus (placeholder « Client, place or date… »), bouton replier (`aria-label="Collapse search"`), liste de boutons (titre, date `formatShortDate`, `Badge` de statut), état chargement (`Skeleton`), vide « No page matches. », erreur « Notion is unreachable » ; sous la liste « N page(s) found in Notion » ;
- sélectionné : titre, date et badge si présents, lien `<a target="_blank" rel="noopener" aria-label="Open in Notion">`, bouton ✕ (`aria-label="Remove page"`) → `onChange(null)`.
- `fetch(route("admin.notion.pages", { search }), { headers: { Accept: "application/json" }, signal })`, debounce 250 ms, `AbortController` qui annule la requête précédente.

Intégration : colonnes construites dans le composant de page pour atteindre l'état ; sous `PartySummary`, si `notion_enabled` : puce (bouton, icône document, titre) ou « + Link a Notion page » ; les deux ouvrent un `Dialog` « Notion page » avec `NotionPagePicker` sur un brouillon initialisé à `row.notion_page` ; « Save » (« Save without page » si brouillon vide) → `router.put(route("admin.transfers.notion-page", row.name), { page_id: draft?.id ?? null }, { preserveScroll: true, onSuccess: fermer })`.

- [ ] **Step 1: Écrire le test navigateur** (token configuré, `NotionPages` simulé dans le conteneur, cf. tâche 3)

```php
it('links, changes and unlinks the notion page of a transfer', function () {
    // transfer 'Pinel' ; mock search → [Mariage Pinel, Mariage Lemoine] ; find → la page choisie
    // visit index → click '+ Link a Notion page' → click 'Link a Notion page…' → type 'Pinel'
    // → click 'Mariage Pinel' → assertSee 'Open in Notion' → click 'Save'
    // → assertSeeIn row 'Mariage Pinel' ; $transfer->fresh()->notionLink->page_id === 'p1'
    // reopen via the chip → click 'Remove page' → click 'Save without page' → notionLink null
    // assertNoJavaScriptErrors()
});

it('hides the notion link without a token', function () {
    // token null → assertDontSee('Link a Notion page')
});
```

- [ ] **Step 2: Lancer — échec attendu** — `vendor/bin/sail artisan test --compact tests/Web/AdminTransfersTest.php` (voir la mémoire « Vite périmé » : pas de `public/hot` pendant les tests navigateur)

- [ ] **Step 3: Implémenter** le composant puis l'intégration ; `vendor/bin/sail npm run build`.

- [ ] **Step 4: Relancer — succès attendu**, puis `vendor/bin/sail npm run lint` / `types` si le projet les définit.

- [ ] **Step 5: Commit** — `feat(notion): sélecteur de fiche Notion sur la liste des transferts`
