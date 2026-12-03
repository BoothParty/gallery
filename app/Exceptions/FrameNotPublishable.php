<?php

namespace App\Exceptions;

use App\Models\Frame;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * A frame was published, or changed while published, without a category, a
 * colour, a theme or a background page: clients could neither find it nor see
 * it. The screen gets the reason as a validation error on `frame`, and nothing
 * is logged.
 */
class FrameNotPublishable extends RuntimeException implements ShouldntReport
{
    public static function for(Frame $frame): self
    {
        return new self("The frame “{$frame->name}” needs a category, a colour, a theme and a background page before it is published.");
    }

    public static function toStay(Frame $frame): self
    {
        return new self("The frame “{$frame->name}” needs a category, a colour, a theme and a background page to stay in the library.");
    }

    public function render(): RedirectResponse
    {
        return back()->withErrors(['frame' => $this->getMessage()]);
    }
}
