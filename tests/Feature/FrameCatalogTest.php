<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FrameOption;
use App\Models\FramePage;

/**
 * A published frame whose one-photo background (and overlay, when asked) is
 * downloaded; the four-photo variant only when asked too.
 */
function catalogFrame(array $attributes = [], bool $withQuad = false, bool $withOverlay = false): Frame
{
    $frame = Frame::factory()->published()->create($attributes);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, FramePage::factory()->for($frame)->downloaded("frames/{$frame->id}-x1")->create(['position' => 0]));

    if ($withQuad) {
        $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, FramePage::factory()->for($frame)->downloaded("frames/{$frame->id}-x4")->create(['position' => 1]));
    }

    if ($withOverlay) {
        $frame->assignPage(FrameLayer::Overlay, FrameVariant::Single, FramePage::factory()->for($frame)->downloaded("frames/{$frame->id}-over")->create(['position' => 2]));
    }

    return $frame->fresh('pages');
}

it('answers 404 for an unknown token', function () {
    $this->get('/cadres/unknown')->assertNotFound();
});

it('shows the client the frames they may browse, newest published first', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $older = catalogFrame(['name' => 'Arche dorée', 'published_at' => now()->subDay()]);
    $newer = catalogFrame(['name' => 'Nuit étoilée'])->fresh('pages');
    catalogFrame(['hidden_at' => now()]);
    Frame::factory()->create();

    $this->get($link->publicUrl())
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn ($page) => $page
            ->component('party/frames')
            ->where('link.orientation', 'portrait')
            ->has('frames', 2)
            ->where('frames.0.id', $newer->uuid)
            ->where('frames.0.name', 'Nuit étoilée')
            ->where('frames.1.id', $older->uuid)
            ->where('samplePhotos.portrait.x4', asset(config('frames.sample_photos.portrait.x4')))
        );
});

it('sends each variant as its background and its overlay without background', function () {
    $link = FrameLink::factory()->create();
    $frame = catalogFrame(['orientation' => FrameOrientation::Landscape, 'width' => 1800, 'height' => 1200], withOverlay: true);
    $background = $frame->pages->firstWhere('position', 0);
    $overlay = $frame->pages->firstWhere('position', 2);

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page
            ->where('frames.0.orientation', 'landscape')
            ->where('frames.0.width', 1800)
            ->where('frames.0.height', 1200)
            ->where('frames.0.variants.x1', [
                'background' => $background->thumbnailUrl(),
                'overlay' => $overlay->transparentThumbnailUrl(),
            ])
            ->where('frames.0.variants.x4', null)
        );
});

it('leaves out an overlay whose version without background is not downloaded yet', function () {
    $link = FrameLink::factory()->create();
    $frame = catalogFrame(withOverlay: true);
    $frame->pages->firstWhere('position', 2)->update(['transparent_image_path' => null, 'transparent_thumbnail_path' => null]);

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page->where('frames.0.variants.x1.overlay', null));
});

it('leaves out a frame none of whose backgrounds is downloaded yet', function () {
    $link = FrameLink::factory()->create();
    Frame::factory()->published()->withPages()->create();

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page->has('frames', 0));
});

it('sends what each frame is filtered by, and the lists in their order', function () {
    $link = FrameLink::factory()->create();
    $frame = catalogFrame();
    $frame->update([
        'color_id' => FrameOption::factory()->create(['kind' => FrameOptionKind::Color, 'label' => 'Vert sauge', 'hex' => '#8a9b7a', 'position' => 0])->id,
        'theme_id' => FrameOption::factory()->create(['kind' => FrameOptionKind::Theme, 'label' => 'Bohème', 'position' => 0])->id,
    ]);
    $frame->addCategory(FrameOption::factory()->create(['label' => 'Mariage'])->id);

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page
            ->where('frames.0.categories', $frame->fresh()->categories->modelKeys())
            ->where('frames.0.color', $frame->color_id)
            ->where('frames.0.theme', $frame->theme_id)
            ->where('options.categories', FrameOption::listOf(FrameOptionKind::Category))
            ->where('options.colors', FrameOption::listOf(FrameOptionKind::Color))
            ->where('options.themes', FrameOption::listOf(FrameOptionKind::Theme))
        );
});

it('counts the visit', function () {
    $link = FrameLink::factory()->create();

    $this->get($link->publicUrl())->assertOk();
    $this->get($link->publicUrl())->assertOk();

    expect($link->fresh()->views)->toBe(2);
});
