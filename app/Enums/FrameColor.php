<?php

namespace App\Enums;

/**
 * The dominant colour of a frame, for clients to browse by. Each carries the
 * hex code of its swatch.
 */
enum FrameColor: string
{
    case Creme = 'creme';
    case Sauge = 'sauge';
    case Rose = 'rose';
    case Terracotta = 'terracotta';
    case Bleu = 'bleu';
    case Blanc = 'blanc';
    case Nuit = 'nuit';
    case Sapin = 'sapin';
    case Pop = 'pop';
    case Disco = 'disco';

    public function label(): string
    {
        return match ($this) {
            self::Creme => 'Cream & gold',
            self::Sauge => 'Sage green',
            self::Rose => 'Dusty pink',
            self::Terracotta => 'Terracotta',
            self::Bleu => 'Blue',
            self::Blanc => 'Black & white',
            self::Nuit => 'Night & gold',
            self::Sapin => 'Fir green',
            self::Pop => 'Pop yellow',
            self::Disco => 'Neon',
        };
    }

    public function hex(): string
    {
        return match ($this) {
            self::Creme => '#d9c49e',
            self::Sauge => '#8a9b7a',
            self::Rose => '#e2b4ab',
            self::Terracotta => '#c0643c',
            self::Bleu => '#7f9fc0',
            self::Blanc => '#171512',
            self::Nuit => '#2b3142',
            self::Sapin => '#24453a',
            self::Pop => '#f2c94c',
            self::Disco => '#e66bb4',
        };
    }
}
