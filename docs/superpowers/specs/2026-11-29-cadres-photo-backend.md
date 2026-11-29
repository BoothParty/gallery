# Cadres photo : architecture back-end

Date : 2026-11-29

## Contexte

Les cadres photobooth sont réalisés sur Canva, dans un dossier « Cadres
photobooth ». La maquette (canvas « Configuration livre d'or audio », page
« Backoffice admin », écran « Cadres photo ») prévoit un écran d'administration
qui récupère ces designs, les fait vérifier (association des pages aux variantes
×1 / ×4, catégories, format) puis les publie dans une bibliothèque consultable
par les clients.

La fonctionnalité est découpée en PR successives :

1. **Architecture back-end** (ce document).
2. Interface back-office avec de fausses données.
3. Synchronisation Canva (OAuth, import des designs et des pages).
4. Suite : branchement de l'interface, catalogue client, etc.

## Objectifs

- Modèles `Frame` et `FramePage`, migrations, enums, factories.
- Règles métier portées par le modèle et testées : publication, ignorer,
  remettre à traiter, association page → variante, visibilité client.
- Un cadre a **toujours** un design Canva : colonne non nulle en base, et un
  code qui le considère comme acquis.

## Non-objectifs

- Contrôleurs, routes, API, interface.
- Synchronisation Canva, détection des emplacements photo, stockage des images
  exportées.
- Lien entre un cadre et une `Party`.
- Gestion des catégories par l'admin (la liste est fixe).
- Autres sources que Canva (upload, autre plateforme) : à ne pas empêcher.

## Approches envisagées pour la source Canva

1. **Colonnes Canva sur `frames`** (retenue). `canva_design_id` non nul et
   unique. Ouvrir à une autre source plus tard = une migration qui rend ces
   colonnes nullables et ajoute une colonne `source`.
2. **Source polymorphe** façon `NotionLink` (`frames.source_type/source_id` +
   table `canva_designs`). Extensible d'emblée, mais une table et une relation
   de plus pour une seule source.
3. **Colonnes génériques** `source` + `external_id`. Le « forcément Canva »
   ne vit plus que dans le code, et les champs propres à Canva n'ont pas de
   place naturelle.

Retenue : la 1, la plus simple, sans rien d'irréversible.

## Conception

### Enums

| Enum               | Cas (valeur)                                                                                                   |
|--------------------|----------------------------------------------------------------------------------------------------------------|
| `FrameStatus`      | `Pending` (`pending`, à traiter), `Published` (`published`, bibliothèque), `Ignored` (`ignored`)               |
| `FrameVariant`     | `Single` (`x1`), `Quad` (`x4`)                                                                                 |
| `FrameOrientation` | `Portrait` (`portrait`), `Landscape` (`landscape`)                                                             |
| `FrameCategory`    | `Wedding`, `Birthday`, `Baptism`, `Corporate`, `Party` (soirée), `Holidays` (fêtes de fin d'année) — valeurs en minuscules |

Les libellés affichés relèvent de la PR d'interface.

### Base

Table `frames` :

| Colonne            | Type                          | Notes                                              |
|--------------------|-------------------------------|----------------------------------------------------|
| `id`               | bigint                        | clé interne                                        |
| `uuid`             | uuid, unique                  | identifiant public (comme `contracts`)             |
| `name`             | string                        | nom affiché, modifiable                            |
| `status`           | string, défaut `pending`      | `FrameStatus`                                      |
| `hidden_at`        | timestamp nullable            | masqué aux clients (comme `pictures`)              |
| `orientation`      | string                        | `FrameOrientation`, détectée puis modifiable       |
| `width`, `height`  | unsigned int                  | dimensions du design en px                         |
| `categories`       | json                          | liste de `FrameCategory`                           |
| `canva_design_id`  | string, **non nul**, unique   | id du design Canva                                 |
| `canva_title`      | string                        | titre du design dans Canva                         |
| `canva_edit_url`   | text                          | lien « Ouvrir dans Canva »                         |
| `canva_updated_at` | timestamp nullable            | dernière modification côté Canva                   |
| `published_at`     | timestamp nullable            | tri « Nouveau » / récents                          |
| timestamps         |                               |                                                    |

Table `frame_pages` :

| Colonne       | Type                         | Notes                                                    |
|---------------|------------------------------|----------------------------------------------------------|
| `id`          | bigint                       |                                                          |
| `frame_id`    | FK, cascade on delete        |                                                          |
| `position`    | unsigned smallint            | index de la page dans le design (0-based)                |
| `photo_slots` | unsigned tinyint nullable    | emplacements détectés, rempli par la synchro             |
| `image_path`  | string nullable              | export PNG, rempli par la synchro                        |
| `variant`     | string nullable              | `FrameVariant`, `null` = page ignorée                    |
| timestamps    |                              |                                                          |

Contraintes : `unique(frame_id, position)` et `unique(frame_id, variant)`. MySQL
autorise plusieurs `NULL` dans un index unique : plusieurs pages ignorées
restent possibles, mais deux pages ne peuvent pas porter la même variante.

### Modèle `Frame`

- Casts : enums, `categories` en `AsEnumCollection::of(FrameCategory::class)`,
  dates.
- Relation `pages()` (triée par `position`).
- Scope `visibleToClients()` : `published` et `hidden_at` nul.
- `canBePublished(): bool` : au moins une catégorie et au moins une page
  associée à une variante.
- `missingVariants(): list<FrameVariant>` : variantes sans page (alimente
  l'avertissement « les clients ne verront que la variante ×1 »).
- `publish()` : lève une exception métier si `! canBePublished()`, sinon
  passe en `published` et renseigne `published_at` (s'il est vide).
- `ignore()` : passe en `ignored` (sert aussi à « Retirer de la
  bibliothèque »).
- `requeue()` : passe en `pending` (« Remettre à traiter »).
- `hide()` / `show()` : renseigne ou vide `hidden_at`.
- `assignVariant(FramePage $page, ?FrameVariant $variant)` : dans une
  transaction, libère la page qui portait déjà cette variante puis l'attribue
  à `$page` (`null` = ignorer la page). Refuse une page d'un autre cadre.

### Factories

`FrameFactory` (design Canva toujours renseigné ; états `published`, `ignored`,
`hidden`, `landscape`, `withPages()` qui crée une page ×1 et une page ×4) et
`FramePageFactory` (états par variante).

### Tests

Feature `FrameTest` : insertion refusée sans `canva_design_id`, unicité de la
variante par cadre, règles de publication, `assignVariant`, scope
`visibleToClients`, transitions de statut.

## Laissé au constructeur

- Nom et emplacement de l'exception métier (`app/Exceptions`).
- Ajout ou non d'un seeder.
