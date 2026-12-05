<?php

namespace App\Enums;

/**
 * What a client sends the studio from their frames page: the frame they
 * chose, their favourites, or an idea of their own.
 */
enum FrameRequestMode: string
{
    case One = 'one';
    case Favorites = 'favorites';
    case Custom = 'custom';
}
