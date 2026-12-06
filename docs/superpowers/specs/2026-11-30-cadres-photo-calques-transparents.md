# Cadres photo : versions transparentes des pages

Date : 2026-11-30 — empilée sur #217 (fonds et calques).

## Pourquoi

Un calque se superpose au fond. L'export Canva actuel est opaque : un calque
cache tout. Chaque page doit donc exister en deux versions, avec et sans fond ;
la version sans fond sert dès que la page est posée en calque.

Vérifié sur le compte réel : l'export PNG `transparent_background: true` est
accepté (design Amblot, page 4 transparente à 23 %, les pages couvertes par une
image pleine page restent opaques).

## Conception (validée par l'utilisateur)

- **Export** : `ExportCanvaFrame` lance deux exports par design, normal et
  `transparent_background: true`, mêmes dimensions ; il porte leurs identifiants
  (`exportIds`, clés `opaque` et `transparent`) d'une relance à l'autre et
  attend les deux. Un échec de l'un fait échouer le job ; le délai de 10 min
  vaut pour les deux. Sur un 429, les identifiants déjà obtenus sont gardés.
  Les pages restent créées/supprimées par position, à un seul endroit.
- **Téléchargement** : `DownloadCanvaFramePage` reçoit les deux liens et stocke
  les deux images (`{position}-{version}.png` et
  `{position}-{version}-transparent.png`) ; les précédentes sont supprimées.
  Colonne `frame_pages.transparent_image_path` (nullable).
- **Ressource** : chaque page envoie `image_url` et `transparent_image_url`.
- **Écran** : les cases Overlay (sur damier) et la ligne « Result » utilisent la
  version transparente ; la bande des pages et les fonds gardent la version
  normale ; sans version transparente encore, repli sur la normale.
- Quota Canva : 2 exports par design synchronisé au lieu de 1.

## Hors périmètre

Déclenchement de la synchro, plafond, retour en « To review » : inchangés.
