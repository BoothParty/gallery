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
     * are composed. A heart reloads the favourites alone: that is not a visit.
     */
    public function show(Request $request, FrameLink $frameLink): Response
    {
        if (! $request->hasHeader('X-Inertia-Partial-Component')) {
            $frameLink->recordVisit();
        }

        $frames = fn () => Frame::query()->shownToClients()->with(['categories', 'colors', 'themes'])
            ->latest('published_at')->latest('id')->get()
            ->map(fn (Frame $frame): array => [
                'id' => $frame->uuid,
                'name' => $frame->name,
                'orientation' => $frame->orientation->value,
                'width' => $frame->width,
                'height' => $frame->height,
                'categories' => $frame->categories->modelKeys(),
                'colors' => $frame->colors->modelKeys(),
                'themes' => $frame->themes->modelKeys(),
                'variants' => [
                    'x1' => $frame->previewUrls(FrameVariant::Single),
                    'x4' => $frame->previewUrls(FrameVariant::Quad),
                ],
            ]);

        return Inertia::render('party/frames', [
            'link' => [
                'orientation' => $frameLink->orientation->value,
                'url' => $frameLink->publicUrl(),
                'client_name' => $frameLink->client_name,
                'client_email' => $frameLink->client_email,
            ],
            'frames' => $frames,
            'options' => fn () => [
                'categories' => FrameOption::listOf(FrameOptionKind::Category),
                'colors' => FrameOption::listOf(FrameOptionKind::Color),
                'themes' => FrameOption::listOf(FrameOptionKind::Theme),
            ],
            'favorites' => fn () => $frameLink->favoriteFrames()->pluck('uuid'),
        ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
