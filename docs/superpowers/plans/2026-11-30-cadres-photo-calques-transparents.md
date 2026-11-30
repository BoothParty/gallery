# Versions transparentes des pages — plan

**Spec :** `docs/superpowers/specs/2026-11-30-cadres-photo-calques-transparents.md`
Exécution dans la session, TDD, une relecture de branche à la fin.

### Tâche 1 : export double, téléchargement double, ressource

- Migration `add_transparent_image_path_to_frame_pages_table` ; `FramePage` fillable.
- `ExportCanvaFrame(Frame, CarbonInterface $canvaUpdatedAt, ?array $exportIds = null, ?CarbonInterface $startedAt = null)`,
  `$exportIds` = `array{opaque?: string, transparent?: string}`. `format(bool $transparent)`.
- `DownloadCanvaFramePage(FramePage $page, string $url, ?string $transparentUrl = null)`.
- `FrameResource` : `transparent_image_url`.
- Tests : `ExportCanvaFrameTest` (deux POST, attente tant qu'un export tourne, échec si l'un échoue, 429 au second POST garde le premier id, délai), `DownloadCanvaFramePageTest` (deux fichiers, suppression des anciens, sans lien transparent), `AdminFramesTest` (URL signée transparente).

### Tâche 2 : écran

- `types.ts` : `transparent_image_url`.
- `FramePreview` : prop `transparent` → image transparente (repli sur la normale), damier derrière.
- `frame-layers.tsx` : cases Overlay et ligne Result en transparent.
- Test navigateur : une case Overlay affiche l'image transparente.
