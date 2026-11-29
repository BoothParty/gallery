# Cadres photo : synchronisation Canva

Date : 2026-11-29

## Contexte

Troisième PR de l'épopée « cadres photo », empilée sur #214 (écran admin avec
données de démo), elle-même sur #213 (modèles `Frame` / `FramePage`).

Les cadres de BoothParty sont des designs Canva rangés dans le dossier
« Cadre_Boothparty » (id `FAFoc662Ts4`). Il contient une centaine de designs,
nommés `date_client` (« 12-12-26_Amblot »), avec quelques exceptions
(« Copie de 23-08-25_Castel », « Duine »). Le nombre de pages va de 1 à 52, la
plupart des designs en ayant 2 à 6. Tous ceux observés sont en portrait.

Cette PR connecte l'appli à Canva, importe les designs en « To review » et
récupère les images de leurs pages. Brancher les actions de l'écran (publier,
ignorer, associer…) sur le serveur reste pour la PR suivante, à une exception
près : la page doit afficher les cadres que la synchro vient d'importer.

## Objectifs

- Connecter l'appli à **un** compte Canva via OAuth, depuis l'écran Frames.
- Synchroniser le dossier toutes les heures et à la demande (bouton « Sync »).
- Importer les nouveaux designs en « To review », dans la limite d'un plafond
  configurable de cadres à traiter.
- Exporter les pages de chaque design en PNG, les stocker sur S3 et les
  afficher dans l'écran.
- Repérer les designs déjà importés qui ont été modifiés dans Canva : nouvelles
  images, et retour en « To review ».

## Non-objectifs

- Enregistrer les actions de l'écran (publier, ignorer, renommer, associer,
  catégories, format, visibilité, actions groupées) : PR suivante.
- Détection automatique (catégories, variantes, emplacements photo) : les
  titres ne portent pas cette information. Seul le ratio est déduit.
- Suppression d'un design dans Canva : le cadre reste tel quel dans l'appli.
- Sous-dossiers : seuls les designs placés directement dans le dossier sont
  lus.
- Webhooks Canva : la synchro interroge le dossier (polling).

## Contraintes Canva (vérifiées dans la doc canva.dev le 2026-11-29)

- OAuth « authorization code » avec PKCE (`S256`). Autorisation :
  `https://www.canva.com/api/oauth/authorize`. Jeton :
  `POST https://api.canva.com/rest/v1/oauth/token`, authentification Basic
  `client_id:client_secret`.
- Scopes : `folder:read design:meta:read design:content:read`. Ils doivent
  être cochés dans le portail développeur Canva.
- Le jeton d'accès expire vite (durée donnée par `expires_in`). Le jeton de
  rafraîchissement **change à chaque rafraîchissement et ne sert qu'une fois**.
- `GET /rest/v1/folders/{id}/items` : 100 éléments par page au plus, avec
  `continuation`, `item_types=design` et `sort_by=modified_descending`. Chaque
  design porte `id`, `title`, `urls.edit_url` (valable 30 jours), `thumbnail`
  (`width`, `height`), `created_at`, `updated_at` (timestamps Unix) et
  `page_count`. Quota : 100 requêtes par minute.
- `POST /rest/v1/exports` puis `GET /rest/v1/exports/{id}` : export asynchrone.
  Le résultat donne une URL par page, valable 24 h. Quotas : 20 créations par
  minute, 500 par jour et par utilisateur ; 75 par design toutes les 5 minutes.
- Une intégration « privée » exige le plan Enterprise, et une intégration
  publique passe par une validation de Canva. **Le premier lot vérifie** que
  l'intégration `OC-AaIpKVU1cohW` fonctionne sur le compte de BoothParty. Le
  compte développeur qui la possède est dans la même équipe Canva que le
  dossier.

## Approches envisagées

**Connexion**
1. **OAuth fait à la main avec le client HTTP de Laravel, jetons chiffrés en
   base** (retenue).
2. Jeton fixe dans `.env` : impossible, le jeton de rafraîchissement change à
   chaque usage.
3. Socialite : aucun fournisseur Canva officiel. En écrire un coûte plus que
   les deux requêtes OAuth, et un paquet communautaire ajouterait une
   dépendance.

**Découpage en jobs**
1. **Un job de synchro, un job d'export par design, un job de téléchargement
   par page** (retenue). L'export Canva se fait par design (une tâche renvoie
   toutes les pages) ; le téléchargement se relance page par page.
2. Un seul job qui fait tout : un échec relance l'export entier.
3. Un export par page : multiplie les tâches d'export par le nombre de pages
   et épuise le quota journalier.

**Design modifié dans Canva**
1. Ignorer les changements après l'import : aperçus faux.
2. **Réexporter et garder l'association par position, avec retour en « To
   review »** (retenue, choix de Clément).

## Conception

### Configuration

Dans `config/services.php`, bloc `canva`, alimenté par `.env` :

| Clé | Variable | Valeur |
|---|---|---|
| `client_id` | `CANVA_CLIENT_ID` | `OC-AaIpKVU1cohW` |
| `client_secret` | `CANVA_CLIENT_SECRET` | dans `.env` uniquement, jamais commité |
| `folder_id` | `CANVA_FOLDER_ID` | `FAFoc662Ts4` |
| `max_pending` | `CANVA_MAX_PENDING` | défaut `20` |

Sans `client_id`, l'écran n'affiche ni « Connect Canva » ni « Sync », et les
routes Canva répondent 404 (comme Notion sans jeton).

### Connexion

- Table `canva_connections`, une seule ligne utile :
  - `access_token` et `refresh_token`, chiffrés (cast `encrypted`), exclus de
    la sérialisation ;
  - `expires_at` ;
  - `user_id`, l'admin qui a connecté (nullable, `nullOnDelete`) ;
  - `last_synced_at` ;
  - timestamps.
- Routes admin :
  - `GET admin/canva/connect` : génère `state` et `code_verifier`, les garde en
    session, puis redirige vers Canva ;
  - `GET admin/canva/callback` : vérifie `state`, échange le code, enregistre
    la connexion (en remplaçant l'ancienne), puis redirige vers
    `admin.frames.index` ;
  - `DELETE admin/canva/connection` : supprime la connexion.
- Un refus sur Canva (`error` dans le callback) ou un `state` invalide renvoie
  sur l'écran Frames avec un message d'erreur flash. Aucune connexion n'est
  créée.
- L'URL de callback (`route('admin.canva.callback')`) est à déclarer dans le
  portail développeur Canva, pour le local comme pour la production.

### Service `App\Services\Canva`

- Point d'entrée unique des appels à l'API, avec le client HTTP de Laravel.
- `accessToken()` rafraîchit le jeton quand il expire dans moins de 5 minutes,
  sous `Cache::lock('canva-token')`, et relit la connexion une fois le verrou
  obtenu (un autre job a pu rafraîchir entre-temps).
- Un refus du rafraîchissement (`invalid_grant` ou 400/401 sur le jeton)
  supprime la connexion et lève `CanvaDisconnected`. Les jobs l'attrapent et
  s'arrêtent sans réessayer.
- Méthodes utiles aux jobs :
  - `folderDesigns(string $folderId): LazyCollection`, qui suit les pages de
    `continuation` ;
  - `createExport(string $designId): string` (id de la tâche) ;
  - `export(string $exportId): array` (statut, URLs).
- Un 429 de Canva fait réessayer le job plus tard (`release` avec délai), sans
  consommer une tentative.

### Base

`frames` gagne `canva_synced_at` (timestamp nullable) : la date de dernière
modification Canva au moment du dernier export réussi. Elle évite de
réexporter un design inchangé, et repère un export jamais abouti.

Rien d'autre ne change dans `frames` ni dans `frame_pages`.

### Jobs

**`SyncCanvaFrames`** (`ShouldBeUnique`) :
- Lancé toutes les heures par le scheduler (`routes/console.php`) et par
  `POST admin/frames/sync`.
- Ne fait rien sans connexion.
- Parcourt le dossier, du plus récemment modifié au plus ancien. Pour chaque
  design :
  - **inconnu** : créé en `pending` si le nombre de cadres `pending` est sous
    `max_pending`, sinon ignoré pour cette fois (le parcours continue, pour
    traiter les designs déjà connus) ;
  - **connu et ignoré** : rien ;
  - **connu, `updated_at` Canva plus récent que `canva_synced_at`** : le titre,
    l'URL d'édition et `canva_updated_at` sont mis à jour. Un cadre publié
    repasse en `pending` (les cadres déjà `pending` le restent), puis un export
    est lancé. Ces retours en review **ne comptent pas** dans le plafond. Le
    cadre **sort du catalogue client** jusqu'à ce qu'un admin le republie, même
    pour une retouche mineure : c'est voulu (validé par Clément) ;
  - **connu, `canva_synced_at` nul** (export jamais abouti) : export relancé.
- À la création d'un cadre :
  - `name` et `canva_title` reprennent le titre ;
  - `canva_edit_url` reprend `urls.edit_url` ;
  - `canva_updated_at` reprend `updated_at` ;
  - `width`, `height` et `orientation` viennent de la miniature : paysage si
    `width > height`, portrait sinon ;
  - `categories` est vide.
- Met à jour `last_synced_at` de la connexion en fin de parcours.

**`ExportCanvaFrame`** (un par design, `ShouldBeUnique` par cadre). Il reçoit
le cadre et le `updated_at` Canva lu par la synchro au moment du lancement :
- Crée l'export PNG de toutes les pages, sur le plus grand côté du ratio connu :
  `height: 1600` en portrait, `width: 1600` en paysage. Pas de fond
  transparent, pour ne pas exiger de plan payant.
- Tant que Canva répond `in_progress`, le job se remet en file avec 10 s de
  délai (`release`), en gardant l'id de la tâche d'export. Au-delà de 10 minutes
  d'attente, il échoue.
- Sur `success` :
  - met à jour les pages du cadre par position : création des positions
    nouvelles, suppression de celles qui n'existent plus (leur variante
    disparaît avec elles), association conservée pour les autres ;
  - lance un `DownloadCanvaFramePage` par page ;
  - renseigne `canva_synced_at` avec le `updated_at` reçu au lancement (et non
    la valeur courante du cadre, qu'une synchro plus récente a pu changer :
    sinon un design modifié pendant l'export ne serait jamais réexporté).
- Sur `failed` : le job échoue (journalisé), `canva_synced_at` reste tel quel,
  et la synchro suivante relancera l'export.

**`DownloadCanvaFramePage`** (un par page) :
- Télécharge l'URL sur le disque `s3`, chemin
  `frames/{frame uuid}/{position}.png`, en écrasant l'ancien fichier.
- Renseigne `image_path`.
- Pour la page 1, met à jour `width` et `height` du cadre avec les dimensions
  réelles du PNG. L'orientation n'est pas touchée : elle reste réglable à la
  main.
- `tries = 3`, `backoff = [10, 60]`, comme `CreatePictureThumbnail`.

### Écran

- `FrameResource` : `image_url` = `SignedStorageUrl::for($page->image_path)`
  quand `image_path` est renseigné, sinon `null`. L'aperçu de repli existant
  prend le relais.
- Props de la page en plus : `canva` = `{ enabled, connected, syncing,
  last_synced_at }`, où
  `syncing` signifie que le verrou unique de `SyncCanvaFrames` est pris.
- En-tête :
  - Canva configuré mais non connecté : bouton « Connect Canva » ;
  - connecté : bouton « Sync » avec un menu (« Sync now », « Disconnect
    Canva ») ;
  - pendant une synchro : le bouton est désactivé avec une icône qui tourne, et
    la page recharge `frames` et `canva` toutes les 5 s (polling Inertia) tant
    que `syncing` est vrai ;
  - le verrou est libéré dès le dossier lu, avant que les images n'arrivent. La
    page continue donc de recharger toutes les 5 s tant qu'un cadre affiché a
    une page sans image **et** que la dernière synchro date de moins de
    10 minutes (`canva.last_synced_at` dans les props). Borné dans le temps, ce
    critère ne boucle pas sur un export en échec, et ne demande ni `Bus::batch`
    ni compteur (choix du rédacteur).
- La page doit relire `frames` quand les props changent (aujourd'hui
  `useState(initialFrames)` les ignore). Les modifications locales encore
  non enregistrées sont alors perdues, ce qui est acceptable tant que les
  actions ne sont pas branchées.
- Erreurs (refus Canva, `state` invalide) : affichées par un toast à partir du
  message flash.

### Déploiement

- Ajouter un rôle `scheduler` dans `config/deploy.yml` uniquement :
  `php artisan schedule:work`, sans healthcheck, comme le rôle `job`.
- Variables `CANVA_*` à ajouter aux secrets Kamal de la production.
- **Préprod** : pas de Canva pour l'instant (ni variables `CANVA_*`, ni rôle
  `scheduler`). Sans `CANVA_CLIENT_ID`, l'écran masque les boutons Canva. Ça
  évite de partager le quota journalier d'exports avec la production, et
  d'éventuels effets d'une seconde connexion OAuth sur celle de la production.
- **Local** : le vrai compte et le vrai dossier, en synchro manuelle (bouton
  « Sync ») ; pas de scheduler lancé en local.

### Tests

- **Connexion** (Feature, `Http::fake`) :
  - la redirection porte `client_id`, les scopes, `code_challenge` et `state` ;
  - le callback échange le code et enregistre des jetons chiffrés ;
  - un `state` invalide ou un refus ne crée rien ;
  - la déconnexion supprime la connexion ;
  - sans `client_id`, les routes répondent 404.
- **Service** : rafraîchissement avant expiration, verrou (un seul appel au
  jeton pour deux demandes), refus → connexion supprimée et `CanvaDisconnected`.
- **`SyncCanvaFrames`** : création en `pending` avec ratio et titre ; plafond
  respecté ; designs ignorés non touchés ; design modifié → retour en `pending`
  et export lancé, hors plafond ; pagination suivie ; sans connexion → rien.
- **`ExportCanvaFrame`** : attente (`release`), succès → pages recréées par
  position avec association conservée, page en trop supprimée,
  téléchargements lancés ; échec → `canva_synced_at` inchangé.
- **`DownloadCanvaFramePage`** (`Storage::fake('s3')`) : fichier écrit,
  `image_path` renseigné, dimensions du cadre mises à jour depuis la page 1.
- **Navigateur** : « Connect Canva » sans connexion, « Sync » avec, aperçu
  affichant l'image quand `image_url` est renseigné.

## Laissé au constructeur

- Le découpage interne du service `Canva` et des jobs, tant que les
  signatures ci-dessus tiennent.
- Le format exact des messages d'erreur et des toasts (en anglais, comme le
  reste de l'admin).
- L'ordre des lots, sous réserve que la connexion vienne en premier et soit
  essayée en vrai avec le compte BoothParty avant d'écrire la synchro. **Si cet
  essai échoue** (intégration refusée sans validation Canva ou plan
  Enterprise), on s'arrête et on revient vers Clément avant d'écrire la suite.
