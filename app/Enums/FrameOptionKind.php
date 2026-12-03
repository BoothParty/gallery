<?php

namespace App\Enums;

/**
 * The lists of values a frame is classified by, which admins edit: the
 * events it suits (several per frame), its colour and its theme (one each).
 */
enum FrameOptionKind: string
{
    case Category = 'category';
    case Color = 'color';
    case Theme = 'theme';
}
