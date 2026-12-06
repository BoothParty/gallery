# Cadres photo : branchement — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** enregistrer chaque action de l'écran « Frames » au fil de l'eau.

**Architecture:** routes admin `PATCH frames/{frame}`, `PATCH frames`, `POST frames/{frame}/{publish|ignore|requeue}` ; l'écran lit ses props et passe par `router.optimistic`.

**Tech Stack:** Laravel 13, Pest 4 (browser via `browserPage()`), Inertia v3 React.

**Spec:** `docs/superpowers/specs/2026-12-01-cadres-photo-branchement.md`

## Global Constraints

- Commandes via Sail ; tests navigateur via le script `webtest.sh` (build puis `public/hot` mis de côté).
- Libellés de l'écran en anglais ; commits en français.
- Pas de nouvelle dépendance.

## Review Focus

- Deux requêtes rapides sur le même cadre (deux catégories cochées d'affilée) : l'état final doit refléter les deux.
- Une réponse de polling arrivant pendant une requête optimiste ne doit pas faire clignoter l'ancien état.
- Le nom vidé puis blur : rien d'envoyé, le champ reprend le nom enregistré.
- Un cadre retiré de la bibliothèque alors que le panneau est ouvert : le panneau suit le nouveau statut.
- Un refus serveur (422) rétablit l'écran et affiche le message.

---

### Task 1: mise à jour d'un cadre

**Files:** `app/Models/Frame.php`, `routes/web.php`, `app/Http/Requests/UpdateFrameRequest.php` (créé), `app/Http/Controllers/Admin/FrameController.php`, `tests/Feature/AdminFramesTest.php`.

- Produces: route `admin.frames.update` (`PATCH admin/frames/{frame:uuid}`), champs `name|categories|orientation|hidden|slots`.
- [ ] Tests (RED) : enregistre nom, catégories, format ; `hidden` true puis false ; `slots` complet écrit les quatre colonnes ; page d'un autre cadre → erreur sur `slots.background.x1` ; même page fond et calque → erreur sur `slots` ; nom vide → erreur `name` ; uuid inconnu → 404 ; invité → login ; colonnes d'emplacement absentes de `Frame::make([...])` (plus fillable).
- [ ] Implémentation : `getRouteKeyName()` → `uuid` ; colonnes retirées de `$fillable` ; contrôleur `update(UpdateFrameRequest, Frame)` : `fill` des champs simples, `hide/show`, `assignPage` pour chaque emplacement, le tout en transaction, puis `to_route('admin.frames.index')`.
- [ ] Vert, pint, commit.

### Task 2: statut et actions groupées

**Files:** `routes/web.php`, `app/Http/Requests/BulkUpdateFramesRequest.php` (créé), `FrameController`, `tests/Feature/AdminFramesTest.php`.

- Produces: `admin.frames.publish|ignore|requeue` (POST), `admin.frames.bulk-update` (`PATCH admin/frames`, champs `frames[]` + un de `add_category|remove_category|orientation|hidden`).
- [ ] Tests (RED) : publier un cadre publiable ; non publiable → erreur `frame` avec le message de `FrameNotPublishable`, statut inchangé ; ignorer ; remettre à traiter ; groupé : ajoute une catégorie sans doublon, en retire une, change le format, masque/affiche ; aucune action ou deux actions → 422 ; uuid inconnu → 422.
- [ ] Implémentation, vert, pint, commit.

### Task 3: écran branché

**Files:** `resources/js/pages/admin/frames/index.tsx`, `frame-sheet.tsx`, `frame-layers.tsx`, `frame-rules.ts`, `tests/Web/AdminFramesTest.php`.

- Consumes: routes des tâches 1 et 2.
- [ ] Tests Web (RED) : publier puis recharger ; placer le fond puis recharger ; renommer (Entrée) puis recharger ; masquer en groupe puis recharger ; nom vidé puis blur → nom d'origine ; `warningFor` « No ×4 background page. ».
- [ ] Implémentation : props au lieu de `useState` ; `send(method, url, data, optimisticChange)` ; `FrameLayers.onChange` et `FrameSheet` envoient des changements partiels ; brouillon du nom ; textes.
- [ ] Vert (fichier Web complet), tsc, commit.
