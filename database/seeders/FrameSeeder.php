<?php

namespace Database\Seeders;

use App\Enums\FrameCategory;
use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Models\Frame;
use Illuminate\Database\Seeder;

/**
 * Demo frames taken from the admin mockup, until the Canva sync brings real
 * ones. Their Canva ids start with `DAGDEMO`, so a second run replaces them
 * instead of adding more.
 */
class FrameSeeder extends Seeder
{
    /**
     * Name, Canva title, categories, landscape, variant of each page, status,
     * days since publication (or detection), hidden.
     *
     * @var list<array{string, string, list<FrameCategory>, bool, list<FrameVariant|null>, FrameStatus, int, bool}>
     */
    private const array FRAMES = [
        ['Bohème champêtre', 'Mariage – Bohème champêtre 10x15', [FrameCategory::Wedding], false, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 2, false],
        ['Arche dorée', 'Mariage arche dorée', [FrameCategory::Wedding], false, [FrameVariant::Single, FrameVariant::Quad, null], FrameStatus::Published, 5, false],
        ['Nuit étoilée', 'Mariage – Nuit étoilée paysage', [FrameCategory::Wedding, FrameCategory::Party], true, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 21, false],
        ['Terracotta', 'Terracotta mariage', [FrameCategory::Wedding], true, [FrameVariant::Single], FrameStatus::Published, 30, false],
        ['Confettis pop', 'Anniv confettis', [FrameCategory::Birthday], false, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 21, false],
        ['Trente ans', '30 ans N&B', [FrameCategory::Birthday], true, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 21, false],
        ['Petit nuage', 'Baptême petit nuage', [FrameCategory::Baptism], false, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 6, false],
        ['Douceur rose', 'Baptême Rose', [FrameCategory::Baptism], false, [FrameVariant::Quad], FrameStatus::Published, 60, false],
        ['Corporate minimal', 'Séminaire template', [FrameCategory::Corporate], true, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 21, false],
        ['Gala noir & or', 'Gala noir or', [FrameCategory::Corporate, FrameCategory::Party], false, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 21, false],
        ['Sapin & paillettes', 'Noël sapin', [FrameCategory::Holidays], false, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 3, false],
        ['Disco', 'Disco night', [FrameCategory::Party, FrameCategory::Birthday], true, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 21, true],
        ['Fleurs séchées', 'Mariage fleurs séchées', [FrameCategory::Wedding], true, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 21, false],
        ['EVJF', 'EVJF Manon', [FrameCategory::Party], false, [FrameVariant::Single, FrameVariant::Quad], FrameStatus::Published, 21, true],
        ['Eucalyptus', 'Mariage – Eucalyptus 10x15 (v2)', [FrameCategory::Wedding], false, [FrameVariant::Single, FrameVariant::Quad, null], FrameStatus::Pending, 0, false],
        ['Néon 18 ans', 'Anniv 18 ans néon', [FrameCategory::Birthday], true, [FrameVariant::Quad, FrameVariant::Single], FrameStatus::Pending, 0, false],
        ['Design sans titre', 'Copie de Design sans titre', [], false, [FrameVariant::Single, null, FrameVariant::Quad], FrameStatus::Pending, 1, false],
        ['Copie de test', 'Copie de test', [], false, [FrameVariant::Single], FrameStatus::Ignored, 14, false],
    ];

    public function run(): void
    {
        Frame::query()->where('canva_design_id', 'like', 'DAGDEMO%')->delete();

        foreach (self::FRAMES as $index => [$name, $title, $categories, $landscape, $variants, $status, $daysAgo, $hidden]) {
            $designId = sprintf('DAGDEMO%02d', $index + 1);

            $frame = Frame::factory()->create([
                'name' => $name,
                'status' => $status,
                'hidden_at' => $hidden ? now() : null,
                'orientation' => $landscape ? FrameOrientation::Landscape : FrameOrientation::Portrait,
                'width' => $landscape ? 1800 : 1200,
                'height' => $landscape ? 1200 : 1800,
                'categories' => $categories,
                'canva_design_id' => $designId,
                'canva_title' => $title,
                'canva_edit_url' => "https://www.canva.com/design/{$designId}/edit",
                'canva_updated_at' => now()->subDays($daysAgo),
                'published_at' => $status === FrameStatus::Published ? now()->subDays($daysAgo) : null,
                'created_at' => now()->subDays($daysAgo),
            ]);

            foreach ($variants as $position => $variant) {
                $frame->pages()->create(['position' => $position, 'variant' => $variant]);
            }
        }
    }
}
