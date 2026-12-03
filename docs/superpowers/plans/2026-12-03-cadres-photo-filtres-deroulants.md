# Filtres de la bibliothèque en menus déroulants — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remplacer les trois rangées de pilules de filtres de la bibliothèque (événement, couleur, ambiance) par trois menus déroulants sur la ligne de recherche.

**Architecture:** Un composant `FrameFilterMenu` réutilisable, bâti sur `components/ui/dropdown-menu.tsx` (groupe radio), utilisé trois fois dans `pages/admin/frames/index.tsx`. Les états de filtre et le calcul de `shown` ne changent pas.

**Tech Stack:** React 19, Inertia v2, Tailwind v4, Radix via `components/ui/dropdown-menu.tsx`, tests navigateur Pest 4.

**Spec:** `docs/superpowers/specs/2026-12-03-cadres-photo-filtres-deroulants.md`

## Global Constraints

- Sail pour toute commande ; Sail tourne avec `FORWARD_DB_PORT=33060` (s'il est arrêté : `FORWARD_DB_PORT=33060 vendor/bin/sail up -d` ; ne jamais arrêter d'autres conteneurs).
- Pas de serveur Vite ; `public/hot` ne doit pas exister. Tests navigateur : `vendor/bin/sail npm run build` puis `tests/Web/AdminFramesTest.php` seul, jamais deux suites en parallèle.
- Libellés des menus : boutons « Event », « Colour », « Theme » ; premières options « All events », « All colours », « All themes ».
- Attributs de test : bouton `data-filter="category" | "color" | "theme"` ; options `data-category-filter` / `data-color-filter` / `data-theme-filter` avec la valeur, `all` pour l'option qui retire le filtre.
- Aucune dépendance ajoutée. Commit en français, conventionnel, terminé par `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Pas de push.

## Review Focus

- Un filtre actif reste visible menu fermé : le bouton affiche la valeur (et la pastille pour une couleur). → test « shows the picked value on the closed menu ».
- Revenir à « All… » retire le filtre et rend toutes les cartes. → test existant sur les catégories (ligne ~44), adapté aux menus.
- Les compteurs des options reflètent la bibliothèque (cadres publiés), pas l'onglet en revue. → assertion de compteur dans le test de filtre.
- Clavier : le menu s'ouvre et se choisit au clavier (fourni par Radix, rien à coder ; vérifier qu'aucune option n'est un `<button>` imbriqué qui casserait la navigation).
- Le menu ne fait pas sauter la mise en page sur petit écran : la ligne passe à la ligne (`flex-wrap`), comme aujourd'hui.

---

### Task 1: Menus déroulants de filtres

**Files:**
- Create: `resources/js/components/frames/frame-filter-menu.tsx`
- Modify: `resources/js/pages/admin/frames/index.tsx` (rangées de pilules d'événement, de couleur et d'ambiance, ~lignes 256-310 ; ligne de recherche ~218)
- Test: `tests/Web/AdminFramesTest.php`

**Interfaces:**
- Produces: `FrameFilterMenu<T extends string>({ name, label, allLabel, value, options, count, onChange })` où `name: "category" | "color" | "theme"`, `label: string` (« Event », « Colour », « Theme »), `allLabel: string`, `value: T | "all"`, `options: { value: T; label: string; hex?: string }[]`, `count: (value: T | "all") => number`, `onChange: (value: T | "all") => void`. La pastille vient de `FrameColorSwatch` (décorative) quand `hex` est fourni. Le bouton est mis en évidence (style « actif » des pilules : `pill(true)` ou variante du bouton) quand `value !== "all"`.

- [ ] **Step 1: Adapter les tests navigateur existants** qui cliquent `[data-category-filter=…]`, `[data-color-filter=…]`, `[data-theme-filter=…]` (lignes ~42-44, ~217-221, ~636-642) : ouvrir d'abord le menu (`->click('[data-filter=category]')`) puis cliquer l'option. L'assertion `assertSeeIn('[data-color-filter=rose]', 'Dusty pink')` se fait menu ouvert.
- [ ] **Step 2: Ajouter** `it('shows the picked value on the closed menu')` : choisir Sage green dans le menu Colour → `assertSeeIn('[data-filter=color]', 'Sage green')` ; choisir « All colours » → `assertSeeIn('[data-filter=color]', 'Colour')` et toutes les cartes reviennent. Et, dans le test de filtre existant, une assertion de compteur : ajouter au test de filtre un cadre Sage green **en revue** (`Frame::factory()` sans `published()`), puis vérifier que l'option `[data-color-filter=sauge]` affiche `2` (les deux cadres publiés Sage green ; celui en revue n'est pas compté).
- [ ] **Step 3: Lancer** `vendor/bin/sail npm run build` puis `vendor/bin/sail artisan test --compact tests/Web/AdminFramesTest.php` → les tests adaptés échouent (pas de `[data-filter]`).
- [ ] **Step 4: Implémenter** `FrameFilterMenu` (`DropdownMenu` + `DropdownMenuRadioGroup` / `DropdownMenuRadioItem`, compteur aligné à droite en `tabular-nums opacity-60`) et l'utiliser trois fois dans la ligne de recherche, entre le champ et le sélecteur de format. Supprimer les trois rangées de pilules. Les états `category`, `color`, `theme` et le calcul de `shown` restent tels quels.
- [ ] **Step 5: Lancer** le build puis `tests/Web/AdminFramesTest.php` seul → tout passe ; puis `vendor/bin/sail artisan test --compact --parallel --testsuite=Unit,Feature` → tout passe.
- [ ] **Step 6: Commit** `feat(frames): filtres de la bibliothèque en menus déroulants`.
