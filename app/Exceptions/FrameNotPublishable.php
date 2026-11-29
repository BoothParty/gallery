<?php

namespace App\Exceptions;

use App\Models\Frame;
use RuntimeException;

/**
 * A frame was published before it had a category and a page mapped to a
 * variant: clients could neither find it nor see it.
 */
class FrameNotPublishable extends RuntimeException
{
    public static function for(Frame $frame): self
    {
        return new self("The frame “{$frame->name}” needs a category and a page mapped to a variant before it is published.");
    }
}
