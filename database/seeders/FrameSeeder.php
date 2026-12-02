<?php

namespace Database\Seeders;

use App\Enums\FrameCategory;
use App\Enums\FrameLayer;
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
     * Name, Canva title, categories, landscape, page count, slots (position
     * of the page in each used slot), status, days since publication (or
     * detection), hidden.
     *
     * @var list<array{string, string, list<FrameCategory>, bool, int, array<string, int>, FrameStatus, int, bool}>
     */
    private const array FRAMES = [
        ['Bohème champêtre', 'Mariage – Bohème champêtre 10x15', [FrameCategory::Wedding], false, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 2, false],
        ['Arche dorée', 'Mariage arche dorée', [FrameCategory::Wedding], false, 3, ['x1_background' => 0, 'x4_background' => 1, 'x4_overlay' => 2], FrameStatus::Published, 5, false],
        ['Nuit étoilée', 'Mariage – Nuit étoilée paysage', [FrameCategory::Wedding, FrameCategory::Party], true, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 21, false],
        ['Terracotta', 'Terracotta mariage', [FrameCategory::Wedding], true, 1, ['x1_background' => 0], FrameStatus::Published, 30, false],
        ['Confettis pop', 'Anniv confettis', [FrameCategory::Birthday], false, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 21, false],
        ['Trente ans', '30 ans N&B', [FrameCategory::Birthday], true, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 21, false],
        ['Petit nuage', 'Baptême petit nuage', [FrameCategory::Baptism], false, 2, ['x1_background' => 0, 'x4_background' => 0, 'x1_overlay' => 1, 'x4_overlay' => 1], FrameStatus::Published, 6, false],
        ['Douceur rose', 'Baptême Rose', [FrameCategory::Baptism], false, 1, ['x1_background' => 0, 'x4_background' => 0], FrameStatus::Published, 60, false],
        ['Corporate minimal', 'Séminaire template', [FrameCategory::Corporate], true, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 21, false],
        ['Gala noir & or', 'Gala noir or', [FrameCategory::Corporate, FrameCategory::Party], false, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 21, false],
        ['Sapin & paillettes', 'Noël sapin', [FrameCategory::Holidays], false, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 3, false],
        ['Disco', 'Disco night', [FrameCategory::Party, FrameCategory::Birthday], true, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 21, true],
        ['Fleurs séchées', 'Mariage fleurs séchées', [FrameCategory::Wedding], true, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 21, false],
        ['EVJF', 'EVJF Manon', [FrameCategory::Party], false, 2, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Published, 21, true],
        ['Eucalyptus', 'Mariage – Eucalyptus 10x15 (v2)', [FrameCategory::Wedding], false, 3, ['x1_background' => 0, 'x4_background' => 1], FrameStatus::Pending, 0, false],
        ['Néon 18 ans', 'Anniv 18 ans néon', [FrameCategory::Birthday], true, 2, ['x1_background' => 1, 'x4_background' => 0], FrameStatus::Pending, 0, false],
        ['Design sans titre', 'Copie de Design sans titre', [], false, 3, ['x1_background' => 0, 'x4_background' => 2], FrameStatus::Pending, 1, false],
        ['Copie de test', 'Copie de test', [], false, 1, ['x1_background' => 0], FrameStatus::Ignored, 14, false],
    ];

    public function run(): void
    {
        Frame::query()->where('canva_design_id', 'like', 'DAGDEMO%')->delete();

        foreach (self::FRAMES as $index => [$name, $title, $categories, $landscape, $pageCount, $slots, $status, $daysAgo, $hidden]) {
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

            $pages = collect(range(0, $pageCount - 1))->map(fn (int $position) => $frame->pages()->create(['position' => $position]));

            foreach ($slots as $slot => $position) {
                [$variant, $layer] = explode('_', $slot);
                $frame->assignPage(FrameLayer::from($layer), FrameVariant::from($variant), $pages[$position]);
            }
        }
    }
}
