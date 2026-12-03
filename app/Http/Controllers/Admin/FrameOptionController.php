<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FrameOptionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateFrameOptionsRequest;
use App\Models\FrameOption;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Saves a whole list of events, colours or themes at once.
 */
class FrameOptionController extends Controller
{
    public function update(UpdateFrameOptionsRequest $request, FrameOptionKind $kind): RedirectResponse
    {
        $requeued = FrameOption::saveList($kind, $request->validated('options'), $request->validated('base'));

        Inertia::flash('frame_options_saved', ['kind' => $kind->value, 'requeued' => $requeued]);

        return to_route('admin.frames.index');
    }
}
