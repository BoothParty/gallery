<?php

namespace App\Http\Controllers;

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FrameOption;
use App\Models\FramePage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class FrameLinkController extends Controller
{
    /**
     * The client's catalogue, reached through the link's token. Every visit
     * counts in the link's stats. The page is kept out of search engines:
     * the token is all it takes to open it.
     */
    public function show(Request $request, FrameLink $frameLink): Response
    {
        $frameLink->recordVisit();

        $frames = Frame::query()->visibleToClients()->with(['pages', 'categories'])
            ->latest('published_at')->latest('id')->get()
            ->map(fn (Frame $frame): array => [
                'id' => $frame->uuid,
                'name' => $frame->name,
                'orientation' => $frame->orientation->value,
                'width' => $frame->width,
                'height' => $frame->height,
                'categories' => $frame->categories->modelKeys(),
                'color' => $frame->color_id,
                'theme' => $frame->theme_id,
                'variants' => [
                    'x1' => $this->variant($frame, FrameVariant::Single),
                    'x4' => $this->variant($frame, FrameVariant::Quad),
                ],
            ])
            ->filter(fn (array $frame): bool => $frame['variants']['x1'] !== null || $frame['variants']['x4'] !== null)
            ->values();

        return Inertia::render('party/frames', [
            'link' => ['orientation' => $frameLink->orientation->value],
            'frames' => $frames,
            'options' => [
                'categories' => FrameOption::listOf(FrameOptionKind::Category),
                'colors' => FrameOption::listOf(FrameOptionKind::Color),
                'themes' => FrameOption::listOf(FrameOptionKind::Theme),
            ],
            'samplePhotos' => array_map(
                fn (array $variants): array => array_map(asset(...), $variants),
                config('frames.sample_photos'),
            ),
        ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * What a variant shows the client: its background and, laid over the
     * sample photo, its overlay without background. A variant whose
     * background is not downloaded yet is not shown; an overlay without its
     * transparent version is left out rather than hiding the photo.
     *
     * @return array{background: string, overlay: string|null}|null
     */
    private function variant(Frame $frame, FrameVariant $variant): ?array
    {
        $page = fn (FrameLayer $layer): ?FramePage => $frame->pages->find($frame->pageIdFor($layer, $variant));
        $background = $page(FrameLayer::Background)?->thumbnailUrl();

        return $background === null ? null : [
            'background' => $background,
            'overlay' => $page(FrameLayer::Overlay)?->transparentThumbnailUrl(),
        ];
    }
}
