<?php

use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Models\Frame;
use Database\Seeders\FrameSeeder;

it('seeds the frames of the mockup, and can run twice', function () {
    $this->seed(FrameSeeder::class);
    $this->seed(FrameSeeder::class);

    expect(Frame::where('status', FrameStatus::Published)->count())->toBe(14)
        ->and(Frame::where('status', FrameStatus::Pending)->count())->toBe(3)
        ->and(Frame::where('status', FrameStatus::Ignored)->count())->toBe(1)
        ->and(Frame::visibleToClients()->count())->toBe(12)
        ->and(Frame::firstWhere('name', 'Design sans titre')->categories)->toBeEmpty()
        ->and(Frame::firstWhere('name', 'Eucalyptus')->pages->pluck('variant')->all())
        ->toBe([FrameVariant::Single, FrameVariant::Quad, null]);
});

it('runs from the database seeder outside production', function () {
    $this->seed();

    expect(Frame::count())->toBe(18)
        ->and(Frame::whereNull('uuid')->count())->toBe(0);
});
