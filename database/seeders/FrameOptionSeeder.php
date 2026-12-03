<?php

namespace Database\Seeders;

use App\Enums\FrameOptionKind;
use App\Models\FrameOption;
use Illuminate\Database\Seeder;

/**
 * The values frames start with, the ones the migration also creates. A value
 * that already exists is left as it is, so a second run adds nothing.
 */
class FrameOptionSeeder extends Seeder
{
    /**
     * Label => hex (null but for colours), per kind, in their order.
     *
     * @var array<string, array<string, string|null>>
     */
    public const array DEFAULTS = [
        'category' => [
            'Wedding' => null,
            'Birthday' => null,
            'Baptism' => null,
            'Corporate' => null,
            'Party' => null,
            'Holidays' => null,
        ],
        'color' => [
            'Cream & gold' => '#d9c49e',
            'Sage green' => '#8a9b7a',
            'Dusty pink' => '#e2b4ab',
            'Terracotta' => '#c0643c',
            'Blue' => '#7f9fc0',
            'Black & white' => '#171512',
            'Night & gold' => '#2b3142',
            'Fir green' => '#24453a',
            'Pop yellow' => '#f2c94c',
            'Neon' => '#e66bb4',
        ],
        'theme' => [
            'Boho & nature' => null,
            'Elegant & classic' => null,
            'Festive & colourful' => null,
            'Minimalist' => null,
            'Night & glitter' => null,
        ],
    ];

    public function run(): void
    {
        foreach (FrameOptionKind::cases() as $kind) {
            foreach (array_keys(self::DEFAULTS[$kind->value]) as $position => $label) {
                FrameOption::query()->firstOrCreate(
                    ['kind' => $kind, 'label' => $label],
                    ['hex' => self::DEFAULTS[$kind->value][$label], 'position' => $position],
                );
            }
        }
    }
}
