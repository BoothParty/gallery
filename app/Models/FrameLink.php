<?php

namespace App\Models;

use App\Enums\FrameOrientation;
use App\Models\Concerns\HasNotionPage;
use Database\Factories\FrameLinkFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The link the studio sends a client to pick the frame printed on their
 * photos. Its token is the public URL. The page only needs the orientation
 * of the booked booth; which booth it is shows on the linked Notion page.
 *
 * @property string $token
 * @property string $client_name
 * @property string $client_email
 * @property FrameOrientation $orientation
 * @property int $views
 * @property Carbon|null $last_visited_at
 */
class FrameLink extends Model
{
    /** @use HasFactory<FrameLinkFactory> */
    use HasFactory, HasNotionPage, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'client_name',
        'client_email',
        'orientation',
    ];

    /**
     * Mirrors the column default.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'views' => 0,
    ];

    /**
     * The token opens the client's page on its own, so it stays out of
     * serialized output.
     *
     * @var list<string>
     */
    protected $hidden = [
        'token',
    ];

    protected static function booting(): void
    {
        static::creating(function (FrameLink $link): void {
            $link->token ??= Str::random(48);
        });
    }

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'orientation' => FrameOrientation::class,
            'last_visited_at' => 'datetime',
        ];
    }

    /**
     * The frames the client hearted, in the order they did.
     *
     * @return BelongsToMany<Frame, $this>
     */
    public function favoriteFrames(): BelongsToMany
    {
        return $this->belongsToMany(Frame::class, 'frame_link_favorites')
            ->withTimestamps()
            ->orderByPivot('created_at')
            ->orderByPivot('frame_id');
    }

    /**
     * What the client sent the studio, newest first.
     *
     * @return HasMany<FrameRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(FrameRequest::class)->latest()->latest('id');
    }

    /**
     * Count a visit of the client's page, in one query so that two visits at
     * the same time both count.
     */
    public function recordVisit(): void
    {
        $this->increment('views', 1, ['last_visited_at' => now()]);
    }

    /**
     * The address sent to the client.
     */
    public function publicUrl(): string
    {
        return route('frame-links.show', $this->token);
    }

    public function notionLinkTitle(): string
    {
        return "Frames for {$this->client_name}";
    }

    public function notionLinkDescription(): string
    {
        return "Link the frames link of {$this->client_name} to its page in the Notion rentals database.";
    }
}
