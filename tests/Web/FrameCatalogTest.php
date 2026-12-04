<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FramePage;

/**
 * A published frame with a downloaded background for each variant asked.
 *
 * @param  list<FrameVariant>  $variants
 */
function browsableFrame(string $name, FrameOrientation $orientation, array $variants): Frame
{
    $frame = Frame::factory()->published()->create([
        'name' => $name,
        'orientation' => $orientation,
        'width' => $orientation === FrameOrientation::Portrait ? 1200 : 1800,
        'height' => $orientation === FrameOrientation::Portrait ? 1800 : 1200,
    ]);

    foreach ($variants as $position => $variant) {
        $page = FramePage::factory()->for($frame)->downloaded("frames/{$frame->id}-{$variant->value}")->create(['position' => $position]);
        $frame->assignPage(FrameLayer::Background, $variant, $page);
    }

    return $frame;
}

it('shows the frames of the booth first, the others as adaptable, in the version asked', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $both = browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single, FrameVariant::Quad]);
    $quadOnly = browsableFrame('Douceur rose', FrameOrientation::Portrait, [FrameVariant::Quad]);
    $landscape = browsableFrame('Nuit étoilée', FrameOrientation::Landscape, [FrameVariant::Single]);

    $page = browserPage(fn () => visit($link->publicUrl()));

    $page->assertSee('Le cadre de vos photos')
        ->assertSeeIn('[data-frames-count]', '3')
        ->assertSeeIn('[data-frames-adaptable]', 'Aussi adaptables à votre borne')
        ->assertSeeIn('[data-frames-adaptable]', 'Ces modèles ont été créés au format paysage')
        ->assertSeeIn('[data-frames-adaptable]', 'Nuit étoilée')
        ->assertDontSeeIn('[data-frames-adaptable]', 'Arche dorée')
        ->assertPresent("[data-frame=\"{$both->uuid}\"] [data-frame-preview=\"x1\"]")
        // Only the four-photo version exists: it shows whatever the toggle says.
        ->assertPresent("[data-frame=\"{$quadOnly->uuid}\"] [data-frame-preview=\"x4\"]")
        ->click('4 photos')
        ->assertPresent("[data-frame=\"{$both->uuid}\"] [data-frame-preview=\"x4\"]")
        ->assertPresent("[data-frame=\"{$landscape->uuid}\"] [data-frame-preview=\"x1\"]")
        ->assertNoJavaScriptErrors();
});

it('tells the client when no frame is published yet', function () {
    $page = browserPage(fn () => visit(FrameLink::factory()->create()->publicUrl()));

    $page->assertSee('Les cadres arrivent bientôt')
        ->assertMissing('[data-frames-count]')
        ->assertNoJavaScriptErrors();
});
