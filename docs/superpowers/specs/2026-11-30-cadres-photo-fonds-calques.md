# Cadres photo : pages de fond et de calque

Date : 2026-11-30

## Contexte

Les cadres photo (PR #213 back-end, #214 écran d'administration, #216 synchro
Canva) associent aujourd'hui chaque page d'un design Canva à **une** variante :
×1 ou ×4 (`frame_pages.variant`, unique par cadre).

C'est insuffisant. Les designs ne contiennent pas les photos : nous les
placerons nous-mêmes plus tard (correctif suivant). Un cadre s'empile donc en
trois couches : **fond** (une page du design), **photos**, puis **calque**
facultatif (une autre page, transparente là où passent les photos). Une même
page peut servir aux deux variantes.

## Objectifs

- Pour chaque variante (×1, ×4), désigner la page de **fond** (obligatoire
  pour que la variante existe) et la page de **calque** (facultative).
- Une page peut servir de fond, ou de calque, aux deux variantes à la fois.
- Une page ne peut pas être à la fois fond et calque.
- Réglage dans le panneau d'édition, en état local comme le reste de l'écran
  (pas encore d'enregistrement serveur).

## Non-objectifs

- Placement des photos et composition fond + photos + calque (correctif
  suivant).
- Export Canva avec fond transparent pour les calques (`transparent_background`
  de l'export PNG). À traiter avec la composition : un export entièrement
  transparent pourrait vider les fonds posés en « arrière-plan de page » dans
  Canva, la question est à trancher à ce moment-là.
- Branchement des actions de l'écran sur le serveur (PR suivante).

## Approches envisagées

1. **Quatre emplacements sur `frames`** (retenue par l'utilisateur) :
   `x1_background_page_id`, `x4_background_page_id`, `x1_overlay_page_id`,
   `x4_overlay_page_id`. La base garantit un seul fond et un seul calque par
   variante ; « les deux » = la même page dans deux colonnes. Coût : deux
   colonnes de plus par variante ajoutée un jour.
2. Table d'affectations `(cadre, variante, rôle, page)` : même garantie,
   extensible, mais une table et un modèle de plus pour deux variantes figées.
3. `role` + `variants` (JSON) sur `frame_pages` : proche de l'existant, mais
   l'unicité par variante ne vit plus que dans le code.

## Conception

### Base

Nouvelle migration (rien n'est déployé, mais #213 est déjà relue : on
n'édite pas ses migrations) :

- `frames` : les quatre colonnes ci-dessus, `foreignId` nullables vers
  `frame_pages`, `nullOnDelete()`. Quand le réexport supprime une page en trop
  (`ExportCanvaFrame`), l'emplacement se vide tout seul.
- `frame_pages` : suppression de l'index `unique(frame_id, variant)` puis de la
  colonne `variant`.

Les pages restent identifiées par leur position : un réexport garde leurs
identifiants, donc les emplacements (comportement actuel de
`ExportCanvaFrame`, dont seul le docblock et le test changent).

### Enum

`FrameLayer` : `Background` (`background`), `Overlay` (`overlay`).

### Modèle `Frame`

- `static slotColumn(FrameLayer $layer, FrameVariant $variant): string` →
  `"{$variant->value}_{$layer->value}_page_id"`.
- `assignPage(FrameLayer $layer, FrameVariant $variant, ?FramePage $page): void`
  remplace `assignVariant`. Met la page dans l'emplacement (ou le vide avec
  `null`) ; une page posée dans une couche est retirée des emplacements de
  l'autre couche. Refuse une page d'un autre cadre (`InvalidArgumentException`,
  comme aujourd'hui).
- `canBePublished()` : au moins une catégorie et au moins un fond.
- `missingVariants()` : variantes sans fond.
- `scopeVisibleToClients()` : publié, non masqué, au moins un fond.
- `FramePage` perd `variant` (fillable, cast).

### Ressource

`FrameResource` envoie les emplacements au niveau du cadre, en identifiants de
page :

```json
"slots": {
  "background": { "x1": 12, "x4": 12 },
  "overlay":    { "x1": null, "x4": 13 }
}
```

Les pages perdent `variant`. `can_be_published` et `missing_variants` suivent
les nouvelles règles, toujours sans requête supplémentaire.

### Écran

Libellés en anglais comme le reste de l'écran : « Background », « Overlay ».

- `types.ts` : `FrameLayer`, `FrameSlots`, `FrameData.slots` ; `variant`
  retiré de `FramePageData`.
- `frame-rules.ts` : `assignPage(frame, layer, variant, pageId | null)` (même
  règle que le modèle), `rolesOf(frame, pageId)` (couche et variantes d'une
  page), et `missingVariants`, `canBePublished`, `coverPage` (fond ×1, sinon
  fond ×4, sinon première page), `warningFor` (« No background page. » au lieu
  de « No page mapped. ») sur les fonds.
- Panneau d'édition, chaque page :

  ```
  ┌─────────┐
  │ page 1  │  Page 1
  └─────────┘
  Background [×1][×4]
  Overlay    [×1][×4]
  ```

  Boutons bascule (`aria-pressed`) : un clic sur un bouton éteint met la page
  dans l'emplacement, un clic sur un bouton allumé vide l'emplacement. La
  carte d'une page utilisée est encadrée comme aujourd'hui. L'aperçu par
  variante montre la page de fond.
- Carte : badges ×1 / ×4 = variante qui a un fond.
- Onglet « To review » : les pages affichées sont celles utilisées (fond ou
  calque), légendées par exemple « P1 → background ×1 ×4 », « P2 → overlay
  ×4 » ; le compteur « +N other pages » compte les autres.
- Textes qui parlent de « map pages to variants » mis à jour.

### Données de démo et factories

- `FrameSeeder` : chaque cadre décrit ses emplacements ; au moins un cadre avec
  une seule page servant de fond aux deux variantes, et quelques calques.
- `FrameFactory::withPages()` : deux pages, fond ×1 et fond ×4. Les états par
  variante de `FramePageFactory` disparaissent.

### Tests

- `FrameTest` : `assignPage` (pose, déplacement, vidage, une page pour deux
  variantes, passage de fond à calque, page d'un autre cadre refusée), règles
  de publication et `visibleToClients` sur les fonds, emplacement vidé quand la
  page est supprimée.
- `AdminFramesTest` (Feature) : forme de `slots`.
- `ExportCanvaFrameTest` : les emplacements survivent au réexport, celui d'une
  page supprimée se vide.
- `tests/Web/AdminFramesTest.php` : bascules du panneau, légendes de l'onglet
  « To review ».

## Décisions prises à la relecture

- Un calque peut être posé sur une variante sans fond : sans effet tant que la
  variante n'a pas de fond ; la composition (correctif suivant) tranchera.
- La migration ajoute un index simple sur `frame_pages.frame_id` avant de
  supprimer `unique(frame_id, variant)`, sur lequel la clé étrangère MySQL peut
  s'appuyer ; elle est jouée une fois contre MySQL.
- Les messages qui parlent encore de « variante associée » suivent :
  `FrameNotPublishable`, « One page per variant » et l'avertissement de
  variante manquante du panneau.

## Laissé au constructeur

- Nom des relations éventuelles vers les pages des emplacements.
- Détail visuel des bascules et de l'encadrement des pages utilisées.

## Révision de l'écran : pages à glisser (2026-11-30)

La grille de bascules par page est remplacée par l'interaction validée sur la
maquette https://claude.ai/artifact/CCx2XFaQmNUiBuDtudoyRS (le modèle et la
ressource ne changent pas) :

- Les pages du design en bande horizontale, défilable ; une page utilisée porte
  ses étiquettes (`BG ×1 ×4`, `OV ×4`).
- Tant qu'aucun emplacement n'est rempli : une seule grande zone « Drag the
  background page here » = fond ×1 et ×4.
- Ensuite, une grille : lignes Background / Overlay, colonnes ×1 / ×4. Tant
  qu'une même page sert aux deux variantes (ou que rien n'est posé), la ligne
  n'a qu'une case large. Pendant un glisser, chaque ligne se découpe en cibles :
  « ×1 only | ×1 + ×4 | ×4 only » sur une case large, « ×1 only | pont ×1 + ×4 |
  ×4 only » sur deux cases. Une case se glisse vers une autre (la page
  déménage) ; lâchée hors des cases, elle est retirée ; un bouton × la retire
  aussi. Pas d'avis ni d'Undo (retirés à la demande de l'utilisateur).
- Ligne « Result » : fond puis calque superposés, par variante. Pas de fausses
  photos : leur position relève du correctif suivant.
- Clic sur une page puis sur une case : même résultat qu'un glisser (clavier,
  tactile). Échap annule.
- Glisser à la souris en Pointer Events, sans nouvelle dépendance
  (`@dnd-kit/core` n'est présent qu'en dépendance indirecte).
- L'aperçu en tête du panneau disparaît : la ligne Result le remplace.
