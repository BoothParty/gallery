<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FrameOption;
use App\Models\FramePage;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake([ComposeFramePreviews::class]);
});

/**
 * A published frame with a one-photo background, the four-photo one when
 * asked, and their images composed.
 */
function catalogFrame(array $attributes = [], bool $withQuad = false): Frame
{
    $frame = Frame::factory()->published()->create($attributes);

    foreach ($withQuad ? FrameVariant::cases() : [FrameVariant::Single] as $position => $variant) {
        $frame->assignPage(FrameLayer::Background, $variant, FramePage::factory()->for($frame)->downloaded("frames/{$frame->id}-{$variant->value}")->create(['position' => $position]));
        $frame->forceFill([
            Frame::thumbnailColumn($variant) => "frames/{$frame->uuid}/{$variant->value}-composed-thumb.webp",
            Frame::previewColumn($variant) => "frames/{$frame->uuid}/{$variant->value}-composed.webp",
        ])->save();
    }

    return $frame;
}

it('answers 404 for an unknown token', function () {
    $this->get('/cadres/unknown')->assertNotFound();
});

it('shows the client the frames they may browse, newest published first', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $older = catalogFrame(['name' => 'Arche dorée', 'published_at' => now()->subDay()]);
    $newer = catalogFrame(['name' => 'Nuit étoilée']);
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
        );
});

it('sends each variant as its composed images, for the grid and the viewer', function () {
    $link = FrameLink::factory()->create();
    $frame = catalogFrame(['orientation' => FrameOrientation::Landscape, 'width' => 1800, 'height' => 1200]);

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page
            ->where('frames.0.orientation', 'landscape')
            ->where('frames.0.width', 1800)
            ->where('frames.0.height', 1200)
            ->where('frames.0.variants.x1', $frame->previewUrls(FrameVariant::Single))
            ->where('frames.0.variants.x4', null)
        );
});

it('leaves out a frame whose images are not composed yet', function () {
    $link = FrameLink::factory()->create();
    $frame = Frame::factory()->published()->create();
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, FramePage::factory()->for($frame)->downloaded('frames/new')->create());

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page->has('frames', 0));
});

it('sends what each frame is filtered by, and the lists in their order', function () {
    $link = FrameLink::factory()->create();
    $frame = catalogFrame();
    $frame->addOption(FrameOptionKind::Color, FrameOption::factory()->create(['kind' => FrameOptionKind::Color, 'label' => 'Vert sauge', 'hex' => '#8a9b7a', 'position' => 0])->id);
    $frame->addOption(FrameOptionKind::Theme, FrameOption::factory()->create(['kind' => FrameOptionKind::Theme, 'label' => 'Bohème', 'position' => 0])->id);
    $frame->addOption(FrameOptionKind::Category, FrameOption::factory()->create(['label' => 'Mariage'])->id);
    $frame = $frame->fresh();

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page
            ->where('frames.0.categories', $frame->categories->modelKeys())
            ->where('frames.0.colors', $frame->colors->modelKeys())
            ->where('frames.0.themes', $frame->themes->modelKeys())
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
