<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFrameRequestRequest;
use App\Models\FrameLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * What a client sends the studio from the page their link opens.
 */
class FrameRequestController extends Controller
{
    public function store(StoreFrameRequestRequest $request, FrameLink $frameLink): RedirectResponse
    {
        DB::transaction(function () use ($request, $frameLink): void {
            $frameRequest = $frameLink->requests()->create($request->safe()->except('frames'));

            foreach ($request->frameIds() as $position => $frameId) {
                $frameRequest->frames()->attach($frameId, ['position' => $position]);
            }
        });

        return back();
    }
}
