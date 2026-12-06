<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FrameOption;
use Database\Seeders\FrameOptionSeeder;
use Database\Seeders\FrameSeeder;

it('seeds the frames of the mockup, and can run twice', function () {
    $this->seed(FrameSeeder::class);
    $this->seed(FrameSeeder::class);
    $eucalyptus = Frame::firstWhere('name', 'Eucalyptus');
    $oneForBoth = Frame::firstWhere('name', 'Douceur rose');

    expect(Frame::where('status', FrameStatus::Published)->count())->toBe(14)
        ->and(Frame::where('status', FrameStatus::Pending)->count())->toBe(3)
        ->and(Frame::where('status', FrameStatus::Ignored)->count())->toBe(1)
        ->and(Frame::visibleToClients()->count())->toBe(12)
        ->and(Frame::firstWhere('name', 'Design sans titre')->categories)->toBeEmpty()
        ->and(Frame::firstWhere('name', 'Gala noir & or')->categories->pluck('label')->all())->toBe(['Corporate', 'Party'])
        ->and(Frame::firstWhere('name', 'Gala noir & or')->colors->pluck('label')->all())->toBe(['Night & gold'])
        ->and(Frame::firstWhere('name', 'Gala noir & or')->themes->pluck('label')->all())->toBe(['Elegant & classic'])
        ->and(FrameOption::count())->toBe(21)
        ->and($eucalyptus->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($eucalyptus->pages[0]->id)
        ->and($eucalyptus->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBe($eucalyptus->pages[1]->id)
        ->and($eucalyptus->pages)->toHaveCount(3)
        ->and($oneForBoth->pages)->toHaveCount(1)
        ->and($oneForBoth->missingVariants())->toBe([]);
});

it('runs from the database seeder outside production', function () {
    $this->seed();

    expect(Frame::count())->toBe(18)
        ->and(Frame::whereNull('uuid')->count())->toBe(0);
});

it('seeds the default options, and can run twice', function () {
    FrameOption::query()->delete();

    $this->seed(FrameOptionSeeder::class);
    $this->seed(FrameOptionSeeder::class);

    expect(FrameOption::count())->toBe(21)
        ->and(FrameOption::ofKind(FrameOptionKind::Color)->pluck('hex', 'label')->all())->toBe(FrameOptionSeeder::DEFAULTS['color'])
        ->and(FrameOption::ofKind(FrameOptionKind::Theme)->pluck('label')->all())->toBe(array_keys(FrameOptionSeeder::DEFAULTS['theme']))
        ->and(FrameOption::ofKind(FrameOptionKind::Category)->pluck('position')->all())->toBe(range(0, 5));
});
