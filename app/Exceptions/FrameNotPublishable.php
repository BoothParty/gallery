<?php

namespace App\Exceptions;

use App\Models\Frame;
use RuntimeException;

/**
 * A frame was published, or changed while published, without a category or
 * a background page: clients could neither find it nor see it.
 */
class FrameNotPublishable extends RuntimeException
{
    public static function for(Frame $frame): self
    {
        return new self("The frame “{$frame->name}” needs a category and a background page before it is published.");
    }

    public static function toStay(Frame $frame): self
    {
        return new self("The frame “{$frame->name}” needs a category and a background page to stay in the library.");
    }
}
