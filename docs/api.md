# API BoothParty

L'API sert surtout au n8n de BoothParty : il crée les soirées et les contrats à
partir des fiches de la base Notion « Locations ». Ce document explique le
montage entre les dépôts, puis comment s'en servir.

## Le montage entre les dépôts

```
BoothParty/gallery (ce dépôt)
  routes/api.php, contrôleurs, FormRequest, Resources
        │  Scramble lit le code (règles de validation, Resources, docblocks)
        ▼
  openapi.json  ← versionné ; OpenApiDocumentTest échoue s'il ne suit plus l'API
        │  fusion sur main qui change openapi.json
        │  → .github/workflows/n8n-node.yml le pousse dans le dépôt du nœud
        ▼
BoothParty/n8n-boothparty-gallery-node
  scripts/generate.cjs régénère nodes/BoothPartyGallery/generated.ts
        │  ce push construit le nœud et publie une release build-N (.tgz)
        ▼
Image n8n (Docker)
  la release est copiée dans N8N_CUSTOM_EXTENSIONS : nœud CUSTOM.boothPartyGallery
```

Ce qu'il faut retenir :

- **La source de vérité est le code Laravel.** On ne touche ni `openapi.json` ni
  `generated.ts` à la main : une règle de validation ou un champ de Resource en
  plus suffit, Scramble le décrit. Un commentaire au-dessus d'une règle devient
  la description du champ dans n8n.
- **`openapi.json` doit être régénéré dans la même PR que le changement d'API**,
  sinon `OpenApiDocumentTest` échoue. Il s'exporte contre la base de test (son
  schéma vient des migrations, et Scramble lit les types de colonnes) : le test
  écrit son export dans `storage/framework/testing/openapi.json`, qu'il suffit
  de copier à la racine.

  ```sh
  lerd artisan test --filter=OpenApiDocumentTest   # échoue et laisse l'export
  cp storage/framework/testing/openapi.json openapi.json
  ```

- **Rien ne part vers n8n avant la fusion sur `main`.** Ensuite, il reste à
  reconstruire l'image n8n avec la nouvelle release du nœud (voir le README du
  dépôt du nœud).

Seules les routes `api/*` protégées par `auth:sanctum` sont décrites : ni le
webhook Documenso, ni l'état public d'une soirée, ni `/api/user`.

## Authentification

Un jeton Sanctum, rattaché à un utilisateur de la galerie :

```sh
lerd artisan user:generate-token --user=admin@boothparty.fr --name=n8n
```

Chaque appel l'envoie en `Authorization: Bearer <jeton>`, avec
`Accept: application/json` pour recevoir les erreurs en JSON. Dans n8n, c'est
l'identifiant « BoothParty Gallery API » (URL de l'app + jeton).

## Lier à une fiche Notion

Les contrats acceptent `notion_page_id`, à la création comme à l'envoi : l'id de la ligne
dans la base Notion « Locations », avec ou sans tirets (le déclencheur Notion
de n8n le donne dans `id`). Les soirées, elles, ne se lient que depuis l'admin.

- La fiche est lue dans Notion **avant** toute création. Introuvable, hors de la
  base configurée ou Notion injoignable : réponse 422 sur `notion_page_id`
  (« This Notion page could not be found. »), et rien n'est créé, ni contrat,
  ni enveloppe Documenso.
- Le lien garde une copie du titre et de l'URL de la fiche, renvoyée dans
  `notion_page` (`{ id, title, url }`, ou `null`).
- À l'envoi, l'app lit dans la fiche le récapitulatif montré au client sur la
  page de signature (date, offre, impression et tirages, options) et le garde
  sur le contrat : il ne bouge plus ensuite, même si la fiche change. Si Notion
  ne répond pas à ce moment-là, l'envoi est refusé (422 sur `contract`) et rien
  ne part chez Documenso : il suffit de réessayer.
- Sans `NOTION_API_TOKEN` côté app, le champ est ignoré.
- À l'envoi (`POST /api/contracts/{id}/send`), la fiche donnée remplace celle
  du contrat, liée une fois le contrat parti ; sans `notion_page_id`, le lien
  existant reste. Pour retirer un lien : l'admin (colonne « Notion page »).

## Parcours d'un contrat

1. **Création** : `POST /api/contracts`, en `multipart/form-data`.

   ```sh
   curl https://boothparty.fr/api/contracts \
     -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
     -F pdf=@contrat-pinel.pdf \
     -F notion_page_id=1a2b3c4d5e6f47a8b9c0d1e2f3a4b5c6
   ```

   Réponse 201 : le contrat (`status: draft`) et `review`, ce que Documenso a
   détecté dans le PDF (champs par signataire, `issues` qui bloqueraient l'envoi).

   Avec `signer_name` et `signer_email` en plus, le contrat part aussitôt. Si le
   PDF ne le permet pas (422) ou si Documenso échoue en route (502), le brouillon
   existe déjà et revient dans `data` : on le renvoie avec l'étape 2 plutôt que
   d'en créer un second.

2. **Envoi** : `POST /api/contracts/{id}/send` avec `signer_name` et
   `signer_email` (et `notion_page_id` si le brouillon n'a pas encore sa fiche). Le contrat passe `sent` et gagne `signing_page_url`, la page
   où le client signe (aucun e-mail n'est envoyé par Documenso : c'est à n8n de
   transmettre ce lien).

3. **Signature** : Documenso prévient l'app par son webhook
   (`POST /api/webhooks/documenso`, hors API publique) ; le contrat passe
   `signed` ou `rejected`. `GET /api/contracts/{id}` donne l'état courant.

`DELETE /api/contracts/{id}` supprime un contrat non signé et son enveloppe.
