<?php

namespace App\Models;

use App\Enums\FrameCategory;
use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use Database\Factories\FrameFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A photobooth frame clients can pick from. Every frame comes from a Canva
 * design, whose pages carry its one-photo and four-photo variants.
 *
 * @property string $canva_design_id
 * @property string $canva_title
 * @property string $canva_edit_url
 */
class Frame extends Model
{
    /** @use HasFactory<FrameFactory> */
    use HasFactory, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'status',
        'hidden_at',
        'orientation',
        'width',
        'height',
        'categories',
        'canva_design_id',
        'canva_title',
        'canva_edit_url',
        'canva_updated_at',
        'published_at',
    ];

    /**
     * Mirrors the column default, and gives a new frame an empty category
     * list rather than none.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => FrameStatus::Pending->value,
        'categories' => '[]',
    ];

    /**
     * The public `uuid` is generated; the primary key stays an integer.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => FrameStatus::class,
            'orientation' => FrameOrientation::class,
            'categories' => AsEnumCollection::of(FrameCategory::class),
            'hidden_at' => 'datetime',
            'canva_updated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<FramePage, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(FramePage::class)->orderBy('position');
    }
}
