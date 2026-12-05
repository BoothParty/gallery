<?php

namespace App\Http\Controllers;

use App\Models\Frame;
use App\Models\FrameLink;
use Illuminate\Http\RedirectResponse;

/**
 * The hearts a client puts on frames, from the page their link opens. Only
 * the frames that page shows can be hearted.
 */
class FrameFavoriteController extends Controller
{
    public function store(FrameLink $frameLink, Frame $frame): RedirectResponse
    {
        abort_unless(Frame::query()->visibleToClients()->whereKey($frame->id)->exists(), 404);

        $frameLink->favoriteFrames()->syncWithoutDetaching([$frame->id]);

        return back();
    }

    public function destroy(FrameLink $frameLink, Frame $frame): RedirectResponse
    {
        $frameLink->favoriteFrames()->detach($frame->id);

        return back();
    }
}
