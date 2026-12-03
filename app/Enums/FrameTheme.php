<?php

namespace App\Enums;

/**
 * The mood of a frame, for clients to browse by.
 */
enum FrameTheme: string
{
    case Boheme = 'boheme';
    case Elegant = 'elegant';
    case Festif = 'festif';
    case Minimal = 'minimal';
    case Nuit = 'nuit';

    public function label(): string
    {
        return match ($this) {
            self::Boheme => 'Boho & nature',
            self::Elegant => 'Elegant & classic',
            self::Festif => 'Festive & colourful',
            self::Minimal => 'Minimalist',
            self::Nuit => 'Night & glitter',
        };
    }
}
