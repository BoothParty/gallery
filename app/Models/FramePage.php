<?php

namespace App\Models;

use Database\Factories\FramePageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One page of a frame's Canva design. Only the pages the frame uses as a
 * background or an overlay reach clients.
 */
class FramePage extends Model
{
    /** @use HasFactory<FramePageFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'position',
        'image_path',
        'transparent_image_path',
    ];

    /**
     * @return BelongsTo<Frame, $this>
     */
    public function frame(): BelongsTo
    {
        return $this->belongsTo(Frame::class);
    }
}
