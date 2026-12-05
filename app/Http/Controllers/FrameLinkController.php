<?php

namespace App\Http\Controllers;

use App\Enums\FrameOptionKind;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FrameOption;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class FrameLinkController extends Controller
{
    /**
     * The client's catalogue, reached through the link's token. Every visit
     * counts in the link's stats. The page is kept out of search engines:
     * the token is all it takes to open it. A frame shows once its images
     * are composed.
     */
    public function show(Request $request, FrameLink $frameLink): Response
    {
        $frameLink->recordVisit();

        $frames = Frame::query()->visibleToClients()->with('categories')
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
                    'x1' => $frame->previewUrls(FrameVariant::Single),
                    'x4' => $frame->previewUrls(FrameVariant::Quad),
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
        ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
