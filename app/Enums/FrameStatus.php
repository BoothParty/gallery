<?php

namespace App\Enums;

/**
 * Where a frame stands: pending review after it is found in Canva, published
 * in the library, or set aside.
 */
enum FrameStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Ignored = 'ignored';
}
