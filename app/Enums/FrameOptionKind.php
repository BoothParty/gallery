<?php

namespace App\Enums;

/**
 * The lists of values a frame is classified by, which admins edit: the
 * events it suits, its colours and its themes, several of each per frame.
 */
enum FrameOptionKind: string
{
    case Category = 'category';
    case Color = 'color';
    case Theme = 'theme';

    /**
     * The relation of `Frame` holding the values of this list, also the key
     * the screens get them under.
     */
    public function relation(): string
    {
        return match ($this) {
            self::Category => 'categories',
            self::Color => 'colors',
            self::Theme => 'themes',
        };
    }
}
