# Liaison d'un modèle à une fiche Notion

Date : 2026-11-27

## Contexte

L'équipe suit chaque location photobooth dans une base Notion. Côté back-office,
un transfert (une `Party` de `kind = transfer`) n'a aucun lien avec sa fiche : on
ne retrouve pas la location d'un transfert, ni l'inverse. La maquette Claude
Design (page « Backoffice admin », modale « Location photobooth ») propose un
sélecteur façon select pour rattacher un transfert à sa page Notion.

On veut une brique générique : n'importe quel modèle doit pouvoir être lié à une
fiche Notion en ajoutant un trait, sans migration par modèle. Le transfert est
le premier branché.

Au passage, les soirées importées depuis Notion portent déjà l'id de leur page
dans `parties.source_key` / `source_event_id`. Ce lien est remplacé par la
nouvelle brique, et les deux colonnes disparaissent.

## Objectifs

- Une table polymorphe `notion_links` et un trait `HasNotionPage` : un modèle se
  branche avec `use HasNotionPage;`.
- Un composant React `NotionPagePicker` repris de la maquette : replié, en
  recherche, sélectionné.
- Sur la liste des transferts : la puce de la fiche liée, ou « + Link a Notion
  page », qui ouvrent une modale avec le sélecteur.
- L'import groupé de soirées depuis Notion crée le lien via la nouvelle brique ;
  `source_key` / `source_event_id` sont supprimés.

## Non-objectifs

- Suggestion automatique d'après le nom du dossier, étiquette « Déjà liée »,
  message « déjà liée au transfert X » : à ajouter plus tard.
- Sélecteur dans la modale de création de transfert : plus tard, le composant
  doit juste pouvoir y être posé.
- Brancher d'autres modèles que `Party`.
- Synchroniser le titre quand la fiche est renommée dans Notion.
- Métadonnées propres aux locations (lieu, formule) dans les résultats.

## Approches envisagées

1. **Table polymorphe `notion_links`** (retenue). Une migration, puis un trait
   suffit pour chaque modèle. Coût : une jointure pour filtrer sur le lien.
2. **Colonnes par table via une macro `$table->notionPage()`**. Requêtes plus
   simples, mais une migration par modèle branché.

Retenue : la 1, l'objectif étant de brancher des modèles sans gérer de
migration à chaque fois.

Pour `source_key` / `source_event_id` : ne remplacer que la partie Notion (en
gardant les colonnes pour legacy et stub) a été écarté au profit d'une
suppression complète, l'abstraction `PartySource` restant générique côté code.

## Conception

### Base

Table `notion_links` :

- `id`, `timestamps` ;
- `morphs('notionable')` + index unique sur le couple : un modèle a au plus une
  fiche ;
- `page_id` (string, indexé) : une même fiche peut être liée à plusieurs
  modèles (la maquette rattache deux transferts à la même location) ;
- `title` (string), `url` (string) : copie au moment du lien, pour afficher la
  puce sans appeler Notion à chaque ligne.

### Modèle et trait

- `NotionLink` : `morphTo notionable`.
- `HasNotionPage` (trait) :
  - `notionLink(): MorphOne` ;
  - `linkNotionPage(NotionPage $page): void` — crée ou remplace le lien ;
  - `unlinkNotionPage(): void` ;
  - supprime le lien quand le modèle est supprimé (`bootHasNotionPage`).
- `NotionPage` : petit objet valeur (`id`, `title`, `url`, `date`, `status`)
  renvoyé par la recherche et passé au trait.

### Accès Notion

Un service `NotionPages` sur la base déjà configurée
(`services.notion.database_id`, propriétés `name`, `date`, `status`) et le SDK
déjà branché (`Notion\Notion`) :

- `search(string $query): list<NotionPage>` — filtre « titre contient » sur la
  propriété `name`. Requête vide : pages dont la date est passée ou du jour, de
  la plus récente à la plus ancienne (on lie un transfert après l'événement ;
  *choix du rédacteur*). Avec une requête : pas de filtre de date, tri par date
  décroissante. 10 résultats au plus. Aucun filtre de statut, contrairement à
  `NotionPartySource`.
- `find(string $pageId): NotionPage` — utilisé à l'enregistrement : on ne fait
  pas confiance au titre ou à l'URL envoyés par le navigateur.

### Routes (admin, `auth`)

- `GET admin/notion/pages?search=` → JSON `list<NotionPage>`. Notion
  injoignable : réponse d'erreur que le composant affiche (« Notion is
  unreachable »).
- `PUT admin/transfers/{transfer}/notion-page` avec `page_id` (string ou
  `null`) → lie (après `find`) ou délie, puis redirection Inertia vers la liste.
  404 si la `Party` n'est pas un transfert, comme `destroy`.

`TransferController::index` charge `notionLink` et expose
`notion_page: { id, title, url } | null` par ligne, plus une prop
`notion_enabled` (jeton `NOTION_API_TOKEN` renseigné).

Sans jeton (dev, CI, préprod non configurée) : la puce et « + Link a Notion
page » sont masquées, et les deux routes répondent 404 (*choix du rédacteur*).

### Front

`resources/js/components/notion-page-picker.tsx` (admin : composants
`components/ui`, styles `admin.css`). Contrôlé : `value: NotionPage | null`,
`onChange`.

- **Replié** : bouton « Link a Notion page… » avec chevron.
- **Recherche** : champ (label accessible) avec recherche à la frappe
  (debounce), liste de résultats (titre, date, badge de statut), état vide,
  état chargement, état erreur, bouton pour replier ; ligne d'indication sous la
  liste (nombre de pages trouvées).
- **Sélectionné** : titre + date, badge de statut, lien externe « Open in
  Notion » (`target=_blank`), bouton ✕ qui revient à l'état replié. Date et
  badge ne s'affichent que pour une page qu'on vient de choisir : à la
  réouverture d'un transfert déjà lié, seuls le titre et le lien sont connus
  (copie en base), sans appel à Notion (*choix du rédacteur*).

Sur `admin/transfers/index` : dans la colonne Name, sous le résumé, la puce de
la fiche liée (titre) ou « + Link a Notion page ». Les deux ouvrent une modale
avec le sélecteur ; « Save » envoie le `PUT`, libellé « Save without page » si
rien n'est sélectionné.

Textes de l'admin en anglais, comme le reste du back-office.

### Import groupé et sources

L'interface `PartySource` gagne deux méthodes, pour que `PartySourceManager` et
`bulkStore` restent ignorants de Notion :

- `link(Party $party, string $eventId, string $name, ?string $url): void` —
  Notion : `linkNotionPage` avec le nom et l'URL de l'événement ; stub : rien.
- `importedParties(list<string> $eventIds): array<string, string>` — id
  d'événement ⇒ nom de la soirée ; Notion : lu dans `notion_links`, limité aux
  `Party` de `kind = event` (une location liée seulement à un transfert n'est
  pas « importée ») ; si plusieurs soirées partagent la page, la plus récente ;
  stub : tableau vide (le badge « déjà importée » disparaît en dev, assumé).

`PartySourceEvent` gagne `url` (Notion : `$page->url`).

`bulkStore` continue de recevoir `source_event_id` au format `clé:id`. Il
retrouve l'événement dans la liste en cache du `PartySourceManager` (celle que
la modale affiche), crée la soirée, puis appelle `link` : aucun appel réseau
pendant la transaction. Événement absent du cache (expiré entre-temps) : la
soirée est quand même liée (titre = nom de la soirée, URL reconstruite par la
source) et un avertissement est journalisé (*choix du rédacteur*). Le front de l'import groupé ne change pas.

### Migration des données

Une migration :

1. insère une ligne `notion_links` par soirée `source_key = 'notion'` :
   `page_id` = partie après `notion:`, `url` reconstruite
   (`https://www.notion.so/` + id sans tirets), `title` = `display_name` à
   défaut `name` ;
2. supprime l'index `(source_key, source_event_id)` puis les deux colonnes.

`down()` recrée les colonnes, sans restaurer les données.

### Import legacy

`ImportLegacyData` retrouve une soirée déjà importée par `name` (unique) au lieu
du couple source. Hypothèse validée : la commande tournera sur une base vide,
donc aucun nom récent ne peut entrer en collision. `SOURCE_KEY` disparaît.

## Tests

- Feature : recherche (Notion simulé via les fixtures existantes de
  `tests/Fixtures/notion`), lien / déliaison d'un transfert, refus sur une
  soirée non-transfert, `notion_page` dans les props de la liste, suppression en
  cascade du lien.
- Mise à jour de `AdminPartiesBulkCreateTest`, `PartySourceManagerTest`,
  `ImportLegacyDataTest`.
- Navigateur : un parcours lier / changer / délier sur la liste des transferts,
  avec un faux `NotionPages` lié dans le conteneur (`Http::fake` ne couvre pas
  le client Guzzle du SDK).

## Laissé au builder

- Emplacement du trait (`app/Models/Concerns` ou équivalent existant).
- Morph map ou nom de classe pour `notionable_type`.
- Délai de debounce, rendu exact des badges de statut.
