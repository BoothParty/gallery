<?php

namespace App\Enums;

/**
 * The layouts a frame comes in: one photo or four. Each gets a background
 * page of the frame's design, and maybe an overlay page.
 */
enum FrameVariant: string
{
    case Single = 'x1';
    case Quad = 'x4';
}
