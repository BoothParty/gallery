<?php

namespace App\Models;

use App\Enums\FrameCategory;
use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Exceptions\FrameNotPublishable;
use Database\Factories\FrameFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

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
        'canva_synced_at',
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
            'canva_synced_at' => 'datetime',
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

    /**
     * Restrict a query to the frames clients may browse: published, not
     * hidden, and still with a page to show — a published frame can lose its
     * last mapped page afterwards.
     *
     * @param  Builder<Frame>  $query
     */
    public function scopeVisibleToClients(Builder $query): void
    {
        $query->where('status', FrameStatus::Published)
            ->whereNull('hidden_at')
            ->whereHas('pages', fn (Builder $pages) => $pages->whereNotNull('variant'));
    }

    /**
     * Whether clients could find the frame (a category) and see it (a page
     * mapped to a variant).
     */
    public function canBePublished(): bool
    {
        return $this->categories->isNotEmpty()
            && $this->pages()->whereNotNull('variant')->exists();
    }

    /**
     * The variants no page carries yet, one-photo first.
     *
     * @return list<FrameVariant>
     */
    public function missingVariants(): array
    {
        $carried = $this->pages()->whereNotNull('variant')->pluck('variant')->all();

        return array_values(array_filter(
            FrameVariant::cases(),
            fn (FrameVariant $variant) => ! in_array($variant, $carried, true),
        ));
    }

    /**
     * Put the frame in the library. The first publication date is kept when
     * it comes back after a review.
     *
     * @throws FrameNotPublishable
     */
    public function publish(): void
    {
        if (! $this->canBePublished()) {
            throw FrameNotPublishable::for($this);
        }

        $this->status = FrameStatus::Published;
        $this->published_at ??= now();
        $this->save();
    }

    /**
     * Set the frame aside, whether it was waiting for review or in the
     * library.
     */
    public function ignore(): void
    {
        $this->update(['status' => FrameStatus::Ignored]);
    }

    /**
     * Send the frame back to review.
     */
    public function requeue(): void
    {
        $this->update(['status' => FrameStatus::Pending]);
    }

    /**
     * Keep the frame out of the clients' catalogue without changing its status.
     */
    public function hide(): void
    {
        $this->update(['hidden_at' => now()]);
    }

    public function show(): void
    {
        $this->update(['hidden_at' => null]);
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /**
     * Map one of the frame's pages to a variant, or leave it out with null.
     * A variant sits on one page only, so the page that carried it is freed
     * first, before the unique index would refuse the move.
     *
     * @throws InvalidArgumentException when the page belongs to another frame.
     */
    public function assignVariant(FramePage $page, ?FrameVariant $variant): void
    {
        if ($page->frame_id !== $this->id) {
            throw new InvalidArgumentException("Page {$page->id} does not belong to the frame “{$this->name}”.");
        }

        DB::transaction(function () use ($page, $variant) {
            if ($variant !== null) {
                $this->pages()
                    ->where('variant', $variant)
                    ->whereKeyNot($page->getKey())
                    ->update(['variant' => null]);
            }

            $page->refresh()->update(['variant' => $variant]);
        });
    }
}
