<?php

namespace App\Models;

use App\Enums\FrameLayer;
use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Exceptions\FrameNotPublishable;
use App\Jobs\ComposeFramePreviews;
use App\Services\SignedStorageUrl;
use Database\Factories\FrameFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * A photobooth frame clients can pick from. Every frame comes from a Canva
 * design. Each variant (one photo, four photos) has a background page, under
 * the photos, and maybe an overlay page, over them; one page can serve both
 * variants.
 *
 * @property string $canva_design_id
 * @property string $canva_title
 * @property string $canva_edit_url
 * @property int|null $color_id
 * @property int|null $theme_id
 * @property-read Collection<int, FrameOption> $categories
 * @property-read FrameOption|null $color
 * @property-read FrameOption|null $theme
 */
class Frame extends Model
{
    /** @use HasFactory<FrameFactory> */
    use HasFactory, HasUuids;

    /**
     * The page slots are left out: only `assignPage()` writes them.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'status',
        'hidden_at',
        'orientation',
        'width',
        'height',
        'color_id',
        'theme_id',
        'canva_design_id',
        'canva_title',
        'canva_edit_url',
        'canva_updated_at',
        'canva_synced_at',
        'published_at',
    ];

    /**
     * Mirrors the column default.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => FrameStatus::Pending->value,
    ];

    /**
     * The database deletes the pages of a deleted frame on its own, but
     * without model events: deleting them through their model first lets
     * each one remove its images from S3, and the frame's own images follow.
     * A query-builder delete skips both hooks and leaves the images behind.
     *
     * A new layer, or a new orientation and with it a new sample photo,
     * changes what clients see: the frame's images are composed again.
     */
    protected static function booting(): void
    {
        static::deleting(function (Frame $frame): void {
            // Without their frame, the pages do not ask for it to be composed again.
            $frame->pages()->get()->each(fn (FramePage $page) => $page->setRelation('frame', null)->delete());

            $paths = [];

            foreach (FrameVariant::cases() as $variant) {
                $paths[] = $frame->getAttribute(self::thumbnailColumn($variant));
                $paths[] = $frame->getAttribute(self::previewColumn($variant));
            }

            $paths = array_values(array_filter($paths));

            if ($paths !== []) {
                DB::afterCommit(fn () => Storage::disk('s3')->delete($paths));
            }
        });

        static::updated(function (Frame $frame): void {
            $watched = ['orientation'];

            foreach (FrameLayer::cases() as $layer) {
                foreach (FrameVariant::cases() as $variant) {
                    $watched[] = self::slotColumn($layer, $variant);
                }
            }

            if ($frame->wasChanged($watched)) {
                $frame->composePreviews();
            }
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
     * Routes find frames by the id the admin screen knows.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => FrameStatus::class,
            'orientation' => FrameOrientation::class,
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
     * The events the frame suits, in the order of their list.
     *
     * @return BelongsToMany<FrameOption, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(FrameOption::class, 'frame_category', 'frame_id', 'frame_option_id')->orderBy('frame_options.position');
    }

    /**
     * @return BelongsTo<FrameOption, $this>
     */
    public function color(): BelongsTo
    {
        return $this->belongsTo(FrameOption::class, 'color_id');
    }

    /**
     * @return BelongsTo<FrameOption, $this>
     */
    public function theme(): BelongsTo
    {
        return $this->belongsTo(FrameOption::class, 'theme_id');
    }

    /**
     * Restrict a query to the frames clients may browse: published, not
     * hidden, and with a background to show — a published frame can lose its
     * last background afterwards.
     *
     * @param  Builder<Frame>  $query
     */
    public function scopeVisibleToClients(Builder $query): void
    {
        $query->where('status', FrameStatus::Published)
            ->whereNull('hidden_at')
            ->where(fn (Builder $slots) => $slots
                ->whereNotNull(self::slotColumn(FrameLayer::Background, FrameVariant::Single))
                ->orWhereNotNull(self::slotColumn(FrameLayer::Background, FrameVariant::Quad)));
    }

    /**
     * Restrict a query to the frames the clients' page shows: visible, with
     * the images of at least one variant composed. Hearts and requests are
     * held to it too, so nothing reaches the studio that the page never showed.
     *
     * @param  Builder<Frame>  $query
     */
    public function scopeShownToClients(Builder $query): void
    {
        $query->visibleToClients()->where(fn (Builder $variants) => $variants
            ->where(fn (Builder $images) => $images->whereNotNull(self::thumbnailColumn(FrameVariant::Single))->whereNotNull(self::previewColumn(FrameVariant::Single)))
            ->orWhere(fn (Builder $images) => $images->whereNotNull(self::thumbnailColumn(FrameVariant::Quad))->whereNotNull(self::previewColumn(FrameVariant::Quad))));
    }

    /**
     * Whether clients could find the frame (a category, a colour, a theme)
     * and see it (a background).
     */
    public function canBePublished(): bool
    {
        return $this->categories->isNotEmpty()
            && $this->color_id !== null
            && $this->theme_id !== null
            && count($this->missingVariants()) < count(FrameVariant::cases());
    }

    /**
     * The variants without a background yet, one-photo first.
     *
     * @return list<FrameVariant>
     */
    public function missingVariants(): array
    {
        return array_values(array_filter(
            FrameVariant::cases(),
            fn (FrameVariant $variant) => $this->pageIdFor(FrameLayer::Background, $variant) === null,
        ));
    }

    /**
     * The column holding the page of a layer for a variant, e.g.
     * `x1_background_page_id`.
     */
    public static function slotColumn(FrameLayer $layer, FrameVariant $variant): string
    {
        return "{$variant->value}_{$layer->value}_page_id";
    }

    /**
     * The id of the page in a layer for a variant, if any.
     */
    public function pageIdFor(FrameLayer $layer, FrameVariant $variant): ?int
    {
        return $this->getAttribute(self::slotColumn($layer, $variant));
    }

    /**
     * The column holding the grid image of a variant, e.g. `x1_thumbnail_path`.
     */
    public static function thumbnailColumn(FrameVariant $variant): string
    {
        return "{$variant->value}_thumbnail_path";
    }

    /**
     * The column holding the viewer image of a variant, e.g. `x1_preview_path`.
     */
    public static function previewColumn(FrameVariant $variant): string
    {
        return "{$variant->value}_preview_path";
    }

    /**
     * Where clients load a variant from, for the grid and for the viewer;
     * null until it is composed, or when the variant has no background.
     *
     * @return array{thumbnail: string, preview: string}|null
     */
    public function previewUrls(FrameVariant $variant): ?array
    {
        $thumbnail = $this->getAttribute(self::thumbnailColumn($variant));
        $preview = $this->getAttribute(self::previewColumn($variant));

        return $thumbnail === null || $preview === null ? null : [
            'thumbnail' => SignedStorageUrl::for($thumbnail),
            'preview' => SignedStorageUrl::for($preview),
        ];
    }

    /**
     * Queue the composition of the images clients see, once the change that
     * calls for it is committed. A short wait lets a burst of changes on the
     * frames screen end in a single job.
     */
    public function composePreviews(): void
    {
        ComposeFramePreviews::dispatch($this)->afterCommit()->delay(5);
    }

    /**
     * Whether the frame shows a page, in any layer of any variant.
     */
    public function usesPage(FramePage $page): bool
    {
        foreach (FrameLayer::cases() as $layer) {
            foreach (FrameVariant::cases() as $variant) {
                if ($this->pageIdFor($layer, $variant) === $page->id) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Give the frame a category, by its option id, if it does not have it
     * yet.
     */
    public function addCategory(int $optionId): void
    {
        $this->categories()->syncWithoutDetaching([$optionId]);
        $this->unsetRelation('categories');
    }

    /**
     * Take a category, by its option id, away from the frame, if it has it.
     */
    public function removeCategory(int $optionId): void
    {
        $this->categories()->detach($optionId);
        $this->unsetRelation('categories');
    }

    /**
     * Apply one change made on the frames screen, in the order the fields
     * come in `UpdateFrameRequest`, then turn it down if it would leave a
     * frame in the library that clients could not find or see. Page slots go
     * through `assignPage()`, so a page never stays in both layers. A frame
     * that was already short of something when it came in (published before
     * colours and themes existed) is not stuck: only a regression is turned
     * down.
     *
     * Colours, themes and categories come as option ids.
     *
     * @param  array{name?: string, orientation?: string, color?: int|string|null, theme?: int|string|null, add_category?: int|string, remove_category?: int|string, hidden?: bool|int|string, assignments?: list<array{layer: string, variant: string, page_id: int|null}>}  $change
     *
     * @throws FrameNotPublishable
     */
    public function applyChange(array $change): void
    {
        $wasPublishable = $this->canBePublished();

        $this->update(Arr::only($change, ['name', 'orientation']));

        foreach (['color', 'theme'] as $field) {
            if (array_key_exists($field, $change)) {
                $this->update(["{$field}_id" => $change[$field] === null ? null : (int) $change[$field]]);
                $this->unsetRelation($field);
            }
        }

        if (isset($change['add_category'])) {
            $this->addCategory((int) $change['add_category']);
        }

        if (isset($change['remove_category'])) {
            $this->removeCategory((int) $change['remove_category']);
        }

        if (array_key_exists('hidden', $change)) {
            filter_var($change['hidden'], FILTER_VALIDATE_BOOLEAN) ? $this->hide() : $this->show();
        }

        foreach ($change['assignments'] ?? [] as $assignment) {
            $this->assignPage(
                FrameLayer::from($assignment['layer']),
                FrameVariant::from($assignment['variant']),
                $assignment['page_id'] === null ? null : $this->pages->find($assignment['page_id']),
            );
        }

        $this->ensureStillPublishable($wasPublishable);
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
     * Turn down a change that took a frame in the library from findable and
     * visible to not, whether or not it was publishable before the change.
     *
     * @throws FrameNotPublishable
     */
    public function ensureStillPublishable(bool $wasPublishable): void
    {
        if ($wasPublishable && $this->status === FrameStatus::Published && ! $this->canBePublished()) {
            throw FrameNotPublishable::toStay($this);
        }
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
     * Keep the frame out of the clients' catalogue without changing its
     * status. A frame already hidden keeps the date it was hidden.
     */
    public function hide(): void
    {
        $this->update(['hidden_at' => $this->hidden_at ?? now()]);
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
     * Put a page in a layer for a variant, or empty that slot with null. A
     * page is never both background and overlay, so it leaves the other
     * layer's slots.
     *
     * @throws InvalidArgumentException when the page belongs to another frame.
     */
    public function assignPage(FrameLayer $layer, FrameVariant $variant, ?FramePage $page): void
    {
        if ($page !== null && $page->frame_id !== $this->id) {
            throw new InvalidArgumentException("Page {$page->id} does not belong to the frame “{$this->name}”.");
        }

        $this->setAttribute(self::slotColumn($layer, $variant), $page?->id);

        if ($page !== null) {
            $otherLayer = $layer === FrameLayer::Background ? FrameLayer::Overlay : FrameLayer::Background;

            foreach (FrameVariant::cases() as $otherVariant) {
                if ($this->pageIdFor($otherLayer, $otherVariant) === $page->id) {
                    $this->setAttribute(self::slotColumn($otherLayer, $otherVariant), null);
                }
            }
        }

        $this->save();
    }
}
