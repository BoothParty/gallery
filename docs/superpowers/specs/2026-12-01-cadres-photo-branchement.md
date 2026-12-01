# Cadres photo : branchement de l'écran sur le serveur

Date : 2026-12-01

## Contexte

Depuis #214, chaque action de l'écran « Frames » ne vit que dans l'état de la
page : un rechargement revient à la base (constaté par l'utilisateur : un
cadre publié retourne dans « To review »). Seules la synchro Canva et la
connexion sont enregistrées.

## Objectifs

- Toute action de l'écran est enregistrée au fil de l'eau, sans bouton
  « Save » : statut (publier, ignorer, remettre à traiter), nom, catégories,
  format, visibilité, pages de fond et de calque, actions groupées.
- L'écran change tout de suite ; si le serveur refuse, il revient en arrière
  et un toast d'erreur s'affiche.

## Non-objectifs

- Catalogue client.
- Formats et variantes personnalisés.

## Approches

- **A. Enregistrement immédiat, mises à jour optimistes d'Inertia v3**
  (retenue) : `router.optimistic(...)` applique le changement aux props, la
  requête part en asynchrone (jamais annulée par la suivante), la réponse
  remplace les props, un échec les rétablit.
- B. Brouillon dans le panneau et bouton « Save » : moins de requêtes, mais
  des changements perdus à la fermeture et une rupture avec le glisser.

## Conception

### Serveur

- `Frame::getRouteKeyName()` → `uuid` : les adresses portent l'identifiant
  que l'écran connaît déjà.
- `PATCH admin/frames/{frame}` (`admin.frames.update`), `UpdateFrameRequest`,
  chaque champ facultatif (`sometimes`) :
  - `name` : requis s'il est envoyé, chaîne, 255 max (espaces retirés par le
    middleware) ;
  - `categories` : liste de `FrameCategory` (vide permise) ;
  - `orientation` : `FrameOrientation` ;
  - `hidden` : booléen → `hide()` / `show()`, seulement s'il change ;
  - `slots` : les quatre emplacements `slots.{background|overlay}.{x1|x4}`,
    entier ou null, page **de ce cadre** (`exists` sur `frame_pages` filtré
    par `frame_id`), une page jamais dans les deux couches. Écrits par
    `assignPage`, dans une transaction.
- Les colonnes d'emplacement sortent de `$fillable` : seul `assignPage` les
  écrit (point laissé par #217). La factory et le seeder passent par
  `assignPage` ou `forceFill`.
- `PATCH admin/frames` (`admin.frames.bulk-update`), `BulkUpdateFramesRequest` :
  `frames` (uuids existants, 1 au moins) et une seule action parmi
  `add_category`, `remove_category`, `orientation`, `hidden`.
- `POST admin/frames/{frame}/publish|ignore|requeue` (`admin.frames.publish`
  …) : `publish()` qui lève `FrameNotPublishable` devient une erreur de
  validation sur `frame` (message de l'exception), pas une 500.
- Chaque action redirige vers `admin.frames.index`.

### Écran

- La page lit `frames` dans ses props ; la copie locale (`useState` +
  resynchronisation) disparaît (point laissé par #214).
- Un seul point d'envoi : `save(frame, change)` → mise à jour optimiste
  de `frames` (avec `withRules`) puis `PATCH`, `preserveScroll`,
  `only: ["frames"]` ; en cas d'erreur, toast avec le premier message.
  Les actions de statut et groupées suivent le même schéma.
- Le panneau et la grille des calques envoient le changement partiel
  (`{ slots }`, `{ categories }`…) plutôt que le cadre entier.
- Nom : brouillon dans le champ, envoyé au blur ou sur Entrée, après trim ;
  vide ou inchangé → rien n'est envoyé, le champ reprend le nom enregistré.
- Textes : « Changes are not saved yet » disparaît ; docblock de la page à
  jour ; « No ×4 variant in this design. » → « No ×4 background page. »
  (idem ×1).

### Tests

- Feature : chaque route (invité refusé, champs enregistrés, emplacements
  via `assignPage`, page d'un autre cadre → 422, page dans deux couches →
  422, nom vide → 422, publication refusée → erreur sur `frame`, actions
  groupées, uuid inconnu → 404).
- Web : publier puis recharger → toujours en bibliothèque ; placer une page
  puis recharger ; renommer puis recharger ; masquer en groupe puis
  recharger ; un refus serveur rétablit l'écran.

## Décisions

- `canBePublished()` lit les attributs en mémoire : sans effet, le
  contrôleur charge le cadre depuis la base à chaque requête.
- Pas de debounce sur les catégories : une requête par clic, les réponses
  périmées sont écartées par Inertia.
