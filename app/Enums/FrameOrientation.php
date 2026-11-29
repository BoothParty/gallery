<?php

namespace App\Enums;

/**
 * Whether a frame prints upright or sideways. Detected from the design's
 * dimensions, then left for an admin to correct.
 */
enum FrameOrientation: string
{
    case Portrait = 'portrait';
    case Landscape = 'landscape';
}
