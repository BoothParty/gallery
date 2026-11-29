# Cadres photo : synchronisation Canva — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Connecter l'appli à Canva (OAuth), importer les designs du dossier « Cadre_Boothparty » en « To review » via des jobs, exporter leurs pages en PNG sur S3 et les afficher dans l'écran Frames.

**Architecture:** `CanvaConnection` (une ligne, jetons chiffrés) et un service `App\Services\Canva` qui porte OAuth, le rafraîchissement sous verrou et les appels API. Trois jobs : `SyncCanvaFrames`, puis `ExportCanvaFrame` (un par design), puis `DownloadCanvaFramePage` (un par page). L'écran gagne Connect / Sync, des props `canva` et un polling pendant la synchro.

**Tech Stack:** Laravel 13 (client HTTP, queues base de données, scheduler), PHP 8.5, Pest 4 (+ navigateur), Inertia React (v3 installé), shadcn.

**Spec:** `docs/superpowers/specs/2026-11-29-cadres-photo-synchro-canva.md`

## Global Constraints

- Commandes via Sail : `vendor/bin/sail artisan test --compact <fichier>`, `vendor/bin/sail bin pint --dirty --format agent`. Tests navigateur via le script qui met `public/hot` de côté (voir le ledger de la PR précédente). Commande : build, `mv public/hot public/hot.bak` le temps du test, puis restauration.
- Fichiers PHP créés via `vendor/bin/sail artisan make:… --no-interaction`.
- Pas de nouvelle dépendance.
- URLs Canva : autorisation `https://www.canva.com/api/oauth/authorize`, API `https://api.canva.com/rest/v1` (jeton : `POST /oauth/token`, Basic `client_id:client_secret`, formulaire).
- Scopes, dans cet ordre : `folder:read design:meta:read design:content:read`.
- Config `services.canva.{client_id, client_secret, folder_id, max_pending}`, variables `CANVA_CLIENT_ID`, `CANVA_CLIENT_SECRET`, `CANVA_FOLDER_ID`, `CANVA_MAX_PENDING` (défaut `20`). Le secret ne va **que** dans `.env`, jamais dans un fichier commité ; ajouter les clés vides dans `.env.example`.
- Sans `services.canva.client_id` : routes Canva en 404 (`abort_if(blank(...), 404)`, comme `NotionPageSearchController`), boutons masqués.
- Textes de l'admin en anglais.
- Stockage : disque `s3`, chemin `frames/{frame uuid}/{position}.png`. URL signée via `SignedStorageUrl::for()`.
- Tous les appels HTTP Canva sont simulés en test (`Http::fake`, `preventStrayRequests` est global).

## Review Focus

1. Deux jobs qui rafraîchissent le jeton en même temps → un seul appel à `/oauth/token`, l'autre relit le nouveau jeton (test tâche 3).
2. Un design modifié dans Canva pendant que son export tourne → `canva_synced_at` prend la date reçue au lancement, et la synchro suivante le réexporte (test tâche 5).
3. Un 429 de Canva → le job est remis en file avec délai, sans perdre la connexion ni marquer d'échec (tests tâches 3 et 4).
4. Le plafond atteint en milieu de parcours → les designs déjà connus et modifiés plus loin dans la liste sont tout de même traités (test tâche 4).
5. Un design qui perd des pages → les pages en trop et leur variante disparaissent, les autres gardent la leur (test tâche 5).

---

### Task 1: Connexion OAuth (back)

**Files:**
- Modify: `config/services.php`, `.env.example`
- Create: migration `create_canva_connections_table`, `app/Models/CanvaConnection.php`
- Create: `app/Services/Canva.php` (partie OAuth), `app/Exceptions/CanvaDisconnected.php`
- Create: `app/Http/Controllers/Admin/CanvaConnectionController.php`
- Modify: `routes/web.php` (groupe admin)
- Test: `tests/Feature/CanvaConnectionTest.php`

**Interfaces:**
- Produces :
  - `canva_connections` : `id`, `access_token` (text), `refresh_token` (text), `expires_at` (timestamp), `user_id` (FK nullable, `nullOnDelete`), `last_synced_at` (timestamp nullable), timestamps.
  - `CanvaConnection` : casts `access_token` / `refresh_token` → `encrypted`, dates ; `$hidden` = les deux jetons ; `static current(): ?self` (dernière ligne).
  - `Canva::authorizeUrl(string $state, string $codeChallenge): string`.
  - `Canva::connect(string $code, string $codeVerifier, User $user): CanvaConnection` : échange le code (`grant_type=authorization_code`, `code_verifier`, `redirect_uri`), supprime toute connexion existante, puis enregistre la nouvelle (`expires_at = now() + expires_in`).
  - Routes : `admin.canva.connect` (GET `admin/canva/connect`), `admin.canva.callback` (GET `admin/canva/callback`), `admin.canva.connection.destroy` (DELETE `admin/canva/connection`).
  - Erreurs du callback (refus, `state` invalide, échange refusé) : redirection vers `admin.frames.index` avec un message flash `canva_error`. Utiliser la donnée flash d'Inertia (`Inertia::flash`) si elle existe dans la version installée (vérifier avec la doc), sinon la session flashée et un partage dans `HandleInertiaRequests`.
  - PKCE : `code_verifier` = 64 caractères aléatoires URL-safe ; `code_challenge` = base64url sans padding de `sha256(verifier, binary)`.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    config(['services.canva.client_id' => 'OC-test', 'services.canva.client_secret' => 'secret']);
});

it('redirects to Canva with PKCE, state and the scopes', function () {
    $response = $this->get(route('admin.canva.connect'));

    $location = $response->assertRedirect()->headers->get('Location');
    parse_str(parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://www.canva.com/api/oauth/authorize?')
        ->and($query)->toMatchArray([
            'client_id' => 'OC-test',
            'response_type' => 'code',
            'code_challenge_method' => 'S256',
            'scope' => 'folder:read design:meta:read design:content:read',
            'redirect_uri' => route('admin.canva.callback'),
        ])
        ->and($query['state'])->toBe(session('canva.state'))
        ->and($query['code_challenge'])->toBe(rtrim(strtr(base64_encode(hash('sha256', session('canva.verifier'), true)), '+/', '-_'), '='));
});

it('stores the encrypted tokens on callback', function () {
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response(['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 14400])]);
    session(['canva.state' => 'abc', 'canva.verifier' => str_repeat('v', 64)]);

    $this->get(route('admin.canva.callback', ['code' => 'code-1', 'state' => 'abc']))->assertRedirect(route('admin.frames.index'));

    $connection = CanvaConnection::current();
    expect($connection->access_token)->toBe('at-1')
        ->and($connection->user_id)->toBe($this->user->id)
        ->and(DB::table('canva_connections')->value('refresh_token'))->not->toBe('rt-1')
        ->and($connection->toArray())->not->toHaveKeys(['access_token', 'refresh_token']);
    Http::assertSent(fn ($request) => $request['grant_type'] === 'authorization_code' && $request['code_verifier'] === str_repeat('v', 64));
});

it('creates nothing on a wrong state or a refusal', function () {
    session(['canva.state' => 'abc', 'canva.verifier' => 'v']);

    $this->get(route('admin.canva.callback', ['code' => 'x', 'state' => 'other']))->assertRedirect(route('admin.frames.index'));
    $this->get(route('admin.canva.callback', ['error' => 'access_denied', 'state' => 'abc']))->assertRedirect(route('admin.frames.index'));

    expect(CanvaConnection::count())->toBe(0);
});

it('disconnects', function () {
    CanvaConnection::factory()->create();

    $this->delete(route('admin.canva.connection.destroy'))->assertRedirect(route('admin.frames.index'));

    expect(CanvaConnection::count())->toBe(0);
});

it('answers 404 when Canva is not configured', function () {
    config(['services.canva.client_id' => null]);

    $this->get(route('admin.canva.connect'))->assertNotFound();
});
```

(Créer `CanvaConnectionFactory`, avec jetons factices et `expires_at` dans 4 h.)

- [ ] **Step 2: Run them to verify they fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/CanvaConnectionTest.php`
Expected : FAIL (routes absentes).

- [ ] **Step 3: Implement config, migration, model, factory, service (OAuth part), controller and routes**

- [ ] **Step 4: Run the tests**

Run: `vendor/bin/sail artisan test --compact tests/Feature/CanvaConnectionTest.php`
Expected : PASS (5 tests).

- [ ] **Step 5: Pint and commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add config .env.example database app routes tests/Feature/CanvaConnectionTest.php
git commit -m "feat(frames): connexion OAuth à Canva"
```

---

### Task 2: Boutons Connect / Disconnect et props `canva`

**Files:**
- Modify: `app/Http/Controllers/Admin/FrameController.php`, `resources/js/pages/admin/frames/index.tsx`, `resources/js/components/frames/types.ts`
- Test: `tests/Feature/AdminFramesTest.php`, `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes : `CanvaConnection::current()`, les routes de la tâche 1.
- Produces : prop `canva: { enabled: boolean, connected: boolean, syncing: boolean, last_synced_at: string | null }`. `syncing` vaut `Cache::has(SyncCanvaFrames::FLAG)` à partir de la tâche 4 ; d'ici là, `false`. Type TS `CanvaState` dans `types.ts`.
- En-tête :
  - `enabled && !connected` : bouton « Connect Canva », simple lien `<a href>` vers `admin.canva.connect`, car c'est une redirection externe et pas une visite Inertia ;
  - `connected` : bouton « Sync » (désactivé jusqu'à la tâche 7) et menu `DropdownMenu` avec « Disconnect Canva », qui appelle `router.delete` ;
  - `!enabled` : aucun bouton.
- Le message flash `canva_error` s'affiche en toast au chargement.

- [ ] **Step 1: Write the failing tests**

Feature :
```php
it('tells the page whether Canva is configured and connected', function () {
    config(['services.canva.client_id' => 'OC-test']);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page->where('canva.enabled', true)->where('canva.connected', false));

    CanvaConnection::factory()->create();

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page->where('canva.connected', true));
});
```

Navigateur :
```php
it('offers to connect Canva, then to sync once connected', function () {
    config(['services.canva.client_id' => 'OC-test']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertSee('Connect Canva')->assertDontSee('Sync')->assertNoJavaScriptErrors();

    CanvaConnection::factory()->create();

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertDontSee('Connect Canva')->assertSee('Sync')->assertNoJavaScriptErrors();
});

it('shows no Canva button when Canva is not configured', function () {
    config(['services.canva.client_id' => null]);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertDontSee('Connect Canva')->assertDontSee('Sync')->assertNoJavaScriptErrors();
});
```

Le `config()` d'un test navigateur s'applique-t-il aux requêtes du navigateur ? Vérifier comme pour `Http::fake` (mémoire : il s'applique aux requêtes de la page). S'il ne s'applique pas, passer par une variable d'environnement de test, et noter la décision dans le ledger. Les tests navigateur existants qui s'attendent à voir « Sync » doivent poser `services.canva.client_id` et une connexion.

- [ ] **Step 2: Run them to verify they fail**
- [ ] **Step 3: Implement the props and the header**
- [ ] **Step 4: Run Feature + browser frames tests** — Expected : PASS.
- [ ] **Step 5: Commit** — `feat(frames): boutons de connexion Canva dans l'écran des cadres`

### Point d'arrêt : essai réel

Pousser la branche, puis demander à Clément de :
1. déclarer l'URL de callback locale (`route('admin.canva.callback')`) dans le portail Canva ;
2. renseigner `CANVA_*` dans son `.env` ;
3. cliquer sur « Connect Canva ».

**Ne pas commencer la tâche 3 avant son retour.** En cas d'échec (intégration refusée), s'arrêter et en discuter.

---

### Task 3: Service Canva (jeton et appels API)

**Files:**
- Modify: `app/Services/Canva.php`
- Create: `app/Exceptions/CanvaRateLimited.php`
- Test: `tests/Feature/Services/CanvaTest.php`

**Interfaces:**
- Produces :
  - `accessToken(): string` : jeton courant. S'il expire dans moins de 5 minutes, rafraîchit (`grant_type=refresh_token`) sous `Cache::lock('canva-token', 30)->block(10)`, en relisant la connexion une fois le verrou obtenu. Un refus (400/401) supprime la connexion et lève `CanvaDisconnected`. Pas de connexion : `CanvaDisconnected`.
  - `folderDesigns(string $folderId): LazyCollection` : éléments `design` de `GET /folders/{id}/items?item_types=design&sort_by=modified_descending&limit=100`, en suivant `continuation`. Chaque élément est le tableau `design` de Canva.
  - `createExport(string $designId, array $format): string` : `POST /exports` avec `{design_id, format}`, renvoie `job.id`.
  - `export(string $exportId): array` : `GET /exports/{id}`, renvoie `['status' => …, 'urls' => list<string>]`.
  - Tout 429 lève `CanvaRateLimited`. Tout 401 sur l'API entraîne un rafraîchissement forcé, puis un seul nouvel essai.

- [ ] **Step 1: Write the failing tests**

```php
it('refreshes the token once, under a lock, when it is about to expire', function () {
    CanvaConnection::factory()->create(['access_token' => 'old', 'refresh_token' => 'rt-1', 'expires_at' => now()->addMinute()]);
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response(['access_token' => 'new', 'refresh_token' => 'rt-2', 'expires_in' => 14400])]);

    $canva = app(Canva::class);

    expect($canva->accessToken())->toBe('new')
        ->and($canva->accessToken())->toBe('new')
        ->and(CanvaConnection::current()->refresh_token)->toBe('rt-2');
    Http::assertSentCount(1);
});

it('drops the connection when Canva refuses the refresh', function () {
    CanvaConnection::factory()->create(['expires_at' => now()->subMinute()]);
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    expect(fn () => app(Canva::class)->accessToken())->toThrow(CanvaDisconnected::class)
        ->and(CanvaConnection::count())->toBe(0);
});

it('follows the folder continuation', function () {
    CanvaConnection::factory()->create();
    Http::fakeSequence('api.canva.com/rest/v1/folders/*')
        ->push(['items' => [['type' => 'design', 'design' => ['id' => 'D1']]], 'continuation' => 'next'])
        ->push(['items' => [['type' => 'design', 'design' => ['id' => 'D2']]]]);

    expect(app(Canva::class)->folderDesigns('F1')->pluck('id')->all())->toBe(['D1', 'D2']);
});

it('turns a 429 into CanvaRateLimited', function () {
    CanvaConnection::factory()->create();
    Http::fake(['api.canva.com/rest/v1/exports' => Http::response([], 429)]);

    app(Canva::class)->createExport('D1', ['type' => 'png']);
})->throws(CanvaRateLimited::class);
```

- [ ] **Step 2–4: fail, implement, pass** — `vendor/bin/sail artisan test --compact tests/Feature/Services/CanvaTest.php`
- [ ] **Step 5: Commit** — `feat(frames): service Canva (jeton, dossier, exports)`

---

### Task 4: Job de synchro, route Sync et scheduler

**Files:**
- Create: migration `add_canva_synced_at_to_frames_table` (`timestamp('canva_synced_at')->nullable()`), `app/Jobs/SyncCanvaFrames.php`
- Modify: `app/Models/Frame.php` (fillable, cast), `routes/console.php`, `routes/web.php`, `app/Http/Controllers/Admin/FrameController.php` (méthode `sync`), `config/deploy.yml` (rôle `scheduler`)
- Test: `tests/Feature/Jobs/SyncCanvaFramesTest.php`, `tests/Feature/AdminFramesTest.php`

**Interfaces:**
- Consumes : `Canva::folderDesigns()`, `CanvaConnection::current()`.
- Produces :
  - `SyncCanvaFrames implements ShouldQueue, ShouldBeUnique` ; `const FLAG = 'canva-syncing'`. `handle(Canva $canva)` : met `Cache::put(FLAG, true, 600)` au début et `Cache::forget(FLAG)` dans un `finally`. Sans connexion : rien. `CanvaDisconnected` : arrêt silencieux. `CanvaRateLimited` : `release(60)`.
  - Règles de parcours, exactement celles de la spec (section « Jobs ») :
    - inconnu et plafond non atteint → création en `pending` ;
    - inconnu et plafond atteint → on passe au suivant ;
    - ignoré → rien ;
    - `updated_at` Canva > `canva_synced_at` → maj de `canva_title`, `canva_edit_url`, `canva_updated_at`, passage de `published` à `pending`, export ;
    - `canva_synced_at` nul → export.

    Le plafond se compte une fois au début (`Frame::where('status', pending)->count()`), puis s'incrémente à chaque création.
  - Création : `name` = `canva_title` = titre ; `canva_design_id` = id ; `canva_edit_url` = `urls.edit_url` ; `canva_updated_at` = `updated_at` (timestamp Unix) ; `width` / `height` = miniature ; `orientation` = paysage si `width > height` ; `categories` vide. Un export est lancé pour chaque création.
  - Export lancé : `ExportCanvaFrame::dispatch($frame, $frame->canva_updated_at)`, défini en tâche 5. En attendant, créer la classe vide avec cette signature, pour que `Bus::fake` puisse l'affirmer.
  - Fin : `last_synced_at = now()` sur la connexion.
  - `POST admin/frames/sync` (`admin.frames.sync`) : 404 si Canva n'est pas configuré, 409 sans connexion. Met le drapeau (600 s), dispatch le job, puis redirige vers `admin.frames.index`.
  - `routes/console.php` : `Schedule::job(new SyncCanvaFrames)->hourly()`.
  - `config/deploy.yml` : rôle `scheduler` (mêmes hôtes, `cmd: php artisan schedule:work`, `options: no-healthcheck: true`).
  - Prop `canva.syncing` = `Cache::has(SyncCanvaFrames::FLAG)`, `canva.last_synced_at` en ISO 8601.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    config(['services.canva.client_id' => 'OC-test', 'services.canva.folder_id' => 'F1', 'services.canva.max_pending' => 2]);
    CanvaConnection::factory()->create();
    Bus::fake([ExportCanvaFrame::class]);
});

function canvaDesign(string $id, int $updatedAt, array $overrides = []): array
{
    return ['type' => 'design', 'design' => array_replace([
        'id' => $id, 'title' => "12-12-26_{$id}", 'urls' => ['edit_url' => "https://www.canva.com/d/{$id}"],
        'thumbnail' => ['width' => 365, 'height' => 548], 'updated_at' => $updatedAt, 'page_count' => 2,
    ], $overrides)];
}

it('imports new designs as pending, up to the cap', function () {
    Http::fake(['api.canva.com/rest/v1/folders/*' => Http::response(['items' => [
        canvaDesign('DA', 300), canvaDesign('DB', 200), canvaDesign('DC', 100),
    ]])]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    expect(Frame::pluck('canva_design_id')->all())->toBe(['DA', 'DB'])
        ->and(Frame::firstWhere('canva_design_id', 'DA'))->name->toBe('12-12-26_DA')
        ->orientation->toBe(FrameOrientation::Portrait)
        ->status->toBe(FrameStatus::Pending);
    Bus::assertDispatchedTimes(ExportCanvaFrame::class, 2);
    expect(CanvaConnection::current()->last_synced_at)->not->toBeNull();
});

it('still sends a modified published frame back to review once the cap is reached', function () {
    Frame::factory()->count(2)->create();
    $published = Frame::factory()->withPages()->published()->create([
        'canva_design_id' => 'DP', 'canva_updated_at' => now()->subDay(), 'canva_synced_at' => now()->subDay(),
    ]);
    Http::fake(['api.canva.com/rest/v1/folders/*' => Http::response(['items' => [
        canvaDesign('DNEW', now()->timestamp), canvaDesign('DP', now()->timestamp, ['title' => 'Renamed']),
    ]])]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    expect(Frame::where('canva_design_id', 'DNEW')->exists())->toBeFalse()
        ->and($published->fresh())->status->toBe(FrameStatus::Pending)->canva_title->toBe('Renamed');
    Bus::assertDispatched(ExportCanvaFrame::class, fn ($job) => $job->frame->is($published));
});

it('leaves ignored and unchanged frames alone', function () {
    Frame::factory()->ignored()->create(['canva_design_id' => 'DI', 'canva_synced_at' => now()->subYear()]);
    Frame::factory()->create(['canva_design_id' => 'DU', 'canva_updated_at' => now()->subDay(), 'canva_synced_at' => now()->subDay()]);
    Http::fake(['api.canva.com/rest/v1/folders/*' => Http::response(['items' => [
        canvaDesign('DI', now()->timestamp), canvaDesign('DU', now()->subDay()->timestamp),
    ]])]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    Bus::assertNotDispatched(ExportCanvaFrame::class);
});

it('does nothing without a connection', function () {
    CanvaConnection::query()->delete();

    (new SyncCanvaFrames)->handle(app(Canva::class));

    expect(Frame::count())->toBe(0);
});
```

Feature (`AdminFramesTest`) : `POST admin.frames.sync` dispatch le job (`Queue::fake`) et met le drapeau ; 409 sans connexion.

- [ ] **Step 2–4: fail, implement, pass**
- [ ] **Step 5: Commit** — `feat(frames): job de synchronisation Canva, bouton Sync et scheduler`

---

### Task 5: Export d'un design

**Files:**
- Modify: `app/Jobs/ExportCanvaFrame.php`
- Create: `app/Jobs/DownloadCanvaFramePage.php` (classe vide avec sa signature, remplie en tâche 6)
- Test: `tests/Feature/Jobs/ExportCanvaFrameTest.php`

**Interfaces:**
- Produces :
  - `ExportCanvaFrame implements ShouldQueue, ShouldBeUniqueUntilProcessing` ; `uniqueId()` = id du cadre. Constructeur : `public Frame $frame, public CarbonInterface $canvaUpdatedAt, public ?string $exportId = null, public ?CarbonInterface $startedAt = null`.
  - `handle(Canva $canva)` :
    - sans `exportId` : `createExport` avec `['type' => 'png', 'height' => 1600]` en portrait ou `['type' => 'png', 'width' => 1600]` en paysage (d'après `width > height`) ;
    - ensuite, et à chaque passage : lecture de `export()` ;
    - `in_progress` : **nouveau dispatch** avec `exportId` et `startedAt`, `->delay(10)`, puis retour. `release()` ne garderait pas l'`exportId`, d'où le nouveau dispatch. Au-delà de 10 min depuis `startedAt` : `fail()` ;
    - `success` : en transaction, pages mises à jour par position (`0..count(urls)-1` : création des manquantes, suppression des `position >= count`), puis `canva_synced_at = canvaUpdatedAt`, puis un `DownloadCanvaFramePage::dispatch($page, $url)` par page ;
    - `failed` : `fail()`, `canva_synced_at` inchangé.
  - `CanvaDisconnected` : arrêt. `CanvaRateLimited` : `release(60)`.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function () {
    CanvaConnection::factory()->create();
    Bus::fake([DownloadCanvaFramePage::class, ExportCanvaFrame::class]);
});

it('waits for Canva by dispatching itself again with the export id', function () {
    $frame = Frame::factory()->create();
    Http::fake([
        'api.canva.com/rest/v1/exports' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
        'api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
    ]);

    (new ExportCanvaFrame($frame, now()))->handle(app(Canva::class));

    Bus::assertDispatched(ExportCanvaFrame::class, fn ($job) => $job->exportId === 'E1');
    Http::assertSent(fn ($request) => $request->url() === 'https://api.canva.com/rest/v1/exports' && $request['format']['height'] === 1600);
});

it('maps pages by position on success, keeping variants and dropping extra pages', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->single()->create(['position' => 0]);
    FramePage::factory()->for($frame)->quad()->create(['position' => 2]);
    $updatedAt = now()->subMinutes(5)->startOfSecond();
    Http::fake(['api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'success', 'urls' => ['https://x/1.png', 'https://x/2.png']]])]);

    (new ExportCanvaFrame($frame, $updatedAt, 'E1', now()))->handle(app(Canva::class));

    expect($frame->pages()->pluck('variant', 'position')->all())->toBe([0 => FrameVariant::Single, 1 => null])
        ->and($frame->fresh()->canva_synced_at->equalTo($updatedAt))->toBeTrue();
    Bus::assertDispatchedTimes(DownloadCanvaFramePage::class, 2);
});

it('keeps canva_synced_at when the export fails', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => null]);
    Http::fake(['api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'failed', 'error' => ['code' => 'internal_failure']]])]);

    $job = (new ExportCanvaFrame($frame, now(), 'E1', now()))->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertFailed();
    expect($frame->fresh()->canva_synced_at)->toBeNull();
});
```

- [ ] **Step 2–4: fail, implement, pass**
- [ ] **Step 5: Commit** — `feat(frames): export PNG des pages d'un design Canva`

---

### Task 6: Téléchargement des pages et URL des images

**Files:**
- Modify: `app/Jobs/DownloadCanvaFramePage.php`, `app/Http/Resources/FrameResource.php`
- Test: `tests/Feature/Jobs/DownloadCanvaFramePageTest.php`, `tests/Feature/AdminFramesTest.php`

**Interfaces:**
- Produces :
  - `DownloadCanvaFramePage implements ShouldQueue` ; `public FramePage $page, public string $url` ; `tries = 3`, `backoff = [10, 60]`.
  - `handle()` : `Http::get($url)->throw()`, puis `Storage::disk('s3')->put("frames/{$frame->uuid}/{$page->position}.png", $body)` et `image_path` renseigné. Si `position === 0` : `width` / `height` du cadre = `getimagesizefromstring($body)`.
  - `FrameResource` : `'image_url' => $page->image_path ? SignedStorageUrl::for($page->image_path) : null`.

- [ ] **Step 1: Write the failing tests**

```php
it('stores the page image and takes the frame size from the first page', function () {
    Storage::fake('s3');
    $frame = Frame::factory()->create(['width' => 365, 'height' => 548]);
    $page = FramePage::factory()->for($frame)->create(['position' => 0]);
    $png = UploadedFile::fake()->image('p.png', 1067, 1600)->getContent();
    Http::fake(['x.test/*' => Http::response($png)]);

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png'))->handle();

    Storage::disk('s3')->assertExists("frames/{$frame->uuid}/0.png");
    expect($page->fresh()->image_path)->toBe("frames/{$frame->uuid}/0.png")
        ->and($frame->fresh())->width->toBe(1067)->height->toBe(1600);
});
```

Feature : `image_url` est non nul et contient `frames/` quand `image_path` est renseigné.

- [ ] **Step 2–4: fail, implement, pass**
- [ ] **Step 5: Commit** — `feat(frames): téléchargement des pages exportées sur S3`

---

### Task 7: Écran — Sync, polling et relecture des props

**Files:**
- Modify: `resources/js/pages/admin/frames/index.tsx`
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Consumes : `admin.frames.sync`, la prop `canva`.
- Produces :
  - « Sync now » (menu du bouton Sync) → `router.post(route("admin.frames.sync"), {}, { preserveScroll: true })`, puis toast « Sync started ».
  - Pendant `canva.syncing` : bouton désactivé, icône `RefreshCwIcon` en `animate-spin`.
  - Polling `usePoll(5000, { only: ["frames", "canva"] }, { autoStart: false })`. Il démarre si `canva.syncing`, ou si une page affichée n'a pas d'`image_url` et que `canva.last_synced_at` date de moins de 10 minutes. Il s'arrête sinon.
  - `frames` relu quand la prop change : `useEffect(() => setFrames(initialFrames), [initialFrames])`. La sélection et le tiroir ouvert restent valides tant que les ids existent.

- [ ] **Step 1: Write the failing browser tests**

```php
it('starts a sync and shows it running', function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();
    Queue::fake();

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Canva sync options"]')
        ->click('Sync now')
        ->assertSee('Sync started')
        ->assertPresent('button[data-syncing="true"]')
        ->assertNoJavaScriptErrors();
    Queue::assertPushed(SyncCanvaFrames::class);
});

it('shows a page image once it is downloaded', function () {
    Storage::fake('s3-public');
    $frame = Frame::factory()->published()->create(['name' => 'Avec image']);
    FramePage::factory()->for($frame)->single()->create(['position' => 0, 'image_path' => 'frames/x/0.png']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertPresent('[data-frame-card="Avec image"] img')->assertNoJavaScriptErrors();
});
```

(Comme en tâche 2 : vérifier que `Queue::fake()` et `config()` s'appliquent aux requêtes de la page. Sinon, affirmer via la table `jobs` et le ledger.)

- [ ] **Step 2–4: fail, implement (build), pass**
- [ ] **Step 5: Commit** — `feat(frames): synchro Canva depuis l'écran, avec rechargement des cadres`

---

### Finalisation

- [ ] `tsc` : seules les 2 erreurs `ImportMeta` déjà connues.
- [ ] Suite complète Unit + Feature, puis `tests/Web/AdminFramesTest.php`.
- [ ] Pousser `feat/frames-canva-sync` et ouvrir la PR contre `feat/frames-admin-ui`. La description rappelle :
  - l'URL de callback à déclarer dans le portail Canva ;
  - les variables `CANVA_*` à ajouter aux secrets Kamal ;
  - le nouveau rôle `scheduler` ;
  - l'absence de Canva en préprod.
