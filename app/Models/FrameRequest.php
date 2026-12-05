<?php

namespace App\Models;

use App\Enums\FrameRequestMode;
use Database\Factories\FrameRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * What a client sent the studio from their frames page. Recorded for the
 * back office only: no status, no follow-up, no notification yet.
 */
class FrameRequest extends Model
{
    /** @use HasFactory<FrameRequestFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'mode',
        'comment',
        'client_name',
        'client_email',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'mode' => FrameRequestMode::class,
        ];
    }

    /**
     * @return BelongsTo<FrameLink, $this>
     */
    public function frameLink(): BelongsTo
    {
        return $this->belongsTo(FrameLink::class);
    }

    /**
     * The frames sent, in the order the client listed them.
     *
     * @return BelongsToMany<Frame, $this>
     */
    public function frames(): BelongsToMany
    {
        return $this->belongsToMany(Frame::class, 'frame_request_frame')
            ->withPivot('position')
            ->orderByPivot('position');
    }
}
