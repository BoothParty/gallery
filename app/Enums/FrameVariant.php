<?php

namespace App\Enums;

/**
 * The layouts a frame comes in: one photo or four. Each is carried by one
 * page of the frame's design.
 */
enum FrameVariant: string
{
    case Single = 'x1';
    case Quad = 'x4';
}
