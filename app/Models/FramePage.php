<?php

namespace App\Models;

use App\Enums\FrameVariant;
use Database\Factories\FramePageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One page of a frame's Canva design. A page with no variant is left out of
 * what clients see.
 */
class FramePage extends Model
{
    /** @use HasFactory<FramePageFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'position',
        'photo_slots',
        'image_path',
        'variant',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'variant' => FrameVariant::class,
        ];
    }

    /**
     * @return BelongsTo<Frame, $this>
     */
    public function frame(): BelongsTo
    {
        return $this->belongsTo(Frame::class);
    }
}
