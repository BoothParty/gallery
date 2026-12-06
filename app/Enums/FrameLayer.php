<?php

namespace App\Enums;

/**
 * Where a page of the design sits in a printed frame: the background goes
 * under the photos, the optional overlay over them.
 */
enum FrameLayer: string
{
    case Background = 'background';
    case Overlay = 'overlay';
}
