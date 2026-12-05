<?php

namespace App\Models;

use App\Enums\FrameOptionKind;
use App\Enums\FrameStatus;
use Database\Factories\FrameOptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One value of a list frames are classified by: an event (with a line of
 * help for the clients' questionnaire), a colour (with the hex code of its
 * swatch) or a theme (with a frame illustrating it in the questionnaire).
 * Each list is shown in the order of its positions.
 *
 * @property FrameOptionKind $kind
 * @property string $label
 * @property string|null $hex
 * @property string|null $help
 * @property int|null $sample_frame_id
 * @property int $position
 * @property-read Frame|null $sampleFrame
 */
class FrameOption extends Model
{
    /** @use HasFactory<FrameOptionFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'kind',
        'label',
        'hex',
        'help',
        'sample_frame_id',
        'position',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => FrameOptionKind::class,
        ];
    }

    /**
     * The frame illustrating a theme in the clients' questionnaire.
     *
     * @return BelongsTo<Frame, $this>
     */
    public function sampleFrame(): BelongsTo
    {
        return $this->belongsTo(Frame::class, 'sample_frame_id');
    }

    /**
     * Restrict a query to one list, in its order.
     *
     * @param  Builder<FrameOption>  $query
     */
    public function scopeOfKind(Builder $query, FrameOptionKind $kind): void
    {
        $query->where('kind', $kind)->orderBy('position');
    }

    /**
     * One list of options, in its order, as the screens show it: colours come
     * with their hex code, events with their line of help, themes with the id
     * of the frame illustrating them.
     *
     * @return list<array{id: int, label: string, hex?: string, help?: string|null, sample_frame?: string|null}>
     */
    public static function listOf(FrameOptionKind $kind): array
    {
        return self::query()->ofKind($kind)->with('sampleFrame:id,uuid')->get()
            ->map(fn (FrameOption $option): array => [
                'id' => $option->id,
                'label' => $option->label,
                ...match ($kind) {
                    FrameOptionKind::Color => ['hex' => $option->hex],
                    FrameOptionKind::Category => ['help' => $option->help],
                    FrameOptionKind::Theme => ['sample_frame' => $option->sampleFrame?->uuid],
                },
            ])
            ->all();
    }

    /**
     * Replace the list of a kind by these options, in this order: those with
     * an id are renamed, the others created, the ones left out deleted. A
     * published frame that loses what made it publishable goes back to
     * review. All of it, or nothing.
     *
     * The list must still be the one the admin started from (`$base`, its
     * ids): one another admin changed meanwhile is refused rather than
     * overwritten. The options, then the frames carrying a removed one, are
     * locked before anything is read from them, so a frame changed at the
     * same time is judged as it was saved. Two saves that deadlock each other
     * are retried.
     *
     * @param  list<array{id?: int|null, label: string, hex?: string|null, help?: string|null, sample_frame?: string|null}>  $options
     * @param  list<int|string>  $base
     * @return int The number of frames sent back to review.
     *
     * @throws ValidationException when the list changed since `$base`.
     */
    public static function saveList(FrameOptionKind $kind, array $options, array $base): int
    {
        return DB::transaction(function () use ($kind, $options, $base) {
            $current = self::query()->where('kind', $kind)->lockForUpdate()->pluck('id')->map(fn (int|string $id) => (int) $id);
            $started = collect($base)->map(fn (mixed $id) => (int) $id)->unique();

            if ($current->sort()->values()->all() !== $started->sort()->values()->all()) {
                throw ValidationException::withMessages(['options' => 'This list changed meanwhile, reopen it.']);
            }

            $removed = $current->diff(array_filter(array_column($options, 'id')))->values();
            $carriers = $removed->isEmpty() ? collect() : self::framesCarrying($kind, $removed)->lockForUpdate()->pluck('id');

            self::query()->whereIn('id', $removed)->delete();
            $sampleFrames = Frame::query()->whereIn('uuid', array_filter(array_column($options, 'sample_frame')))->pluck('id', 'uuid');

            foreach ($options as $position => $option) {
                self::query()->updateOrCreate(
                    ['id' => $option['id'] ?? null, 'kind' => $kind],
                    [
                        'label' => trim($option['label']),
                        'hex' => $kind === FrameOptionKind::Color ? $option['hex'] : null,
                        'help' => $kind === FrameOptionKind::Category ? (trim($option['help'] ?? '') ?: null) : null,
                        'sample_frame_id' => $kind === FrameOptionKind::Theme ? $sampleFrames[$option['sample_frame'] ?? ''] ?? null : null,
                        'position' => $position,
                    ],
                );
            }

            if ($carriers->isEmpty()) {
                return 0;
            }

            return Frame::query()
                ->with(['categories' => fn (BelongsToMany $categories) => $categories->sharedLock()])
                ->whereIn('id', $carriers)
                ->where('status', FrameStatus::Published)
                ->lockForUpdate()
                ->get()
                ->reject(fn (Frame $frame) => $frame->canBePublished())
                ->each(fn (Frame $frame) => $frame->requeue())
                ->count();
        }, attempts: 3);
    }

    /**
     * Lock the options a change on frames points at, so none is deleted
     * before the change is saved. One deleted since the request was
     * validated is a validation error on its field, as if it had been gone
     * before.
     *
     * @param  array<string, mixed>  $change
     *
     * @throws ValidationException
     */
    public static function lockReferencedBy(array $change): void
    {
        $fields = ['add_category' => FrameOptionKind::Category, 'color' => FrameOptionKind::Color, 'theme' => FrameOptionKind::Theme];

        foreach ($fields as $field => $kind) {
            if (isset($change[$field]) && self::query()->whereKey($change[$field])->where('kind', $kind)->sharedLock()->first() === null) {
                throw ValidationException::withMessages([$field => __('validation.exists', ['attribute' => str_replace('_', ' ', $field)])]);
            }
        }
    }

    /**
     * The frames carrying one of these options, whatever their status.
     *
     * @param  Collection<int, int>  $optionIds
     * @return Builder<Frame>
     */
    private static function framesCarrying(FrameOptionKind $kind, Collection $optionIds): Builder
    {
        return match ($kind) {
            FrameOptionKind::Category => Frame::query()->whereHas('categories', fn (Builder $categories) => $categories->whereIn('frame_options.id', $optionIds)),
            FrameOptionKind::Color => Frame::query()->whereIn('color_id', $optionIds),
            FrameOptionKind::Theme => Frame::query()->whereIn('theme_id', $optionIds),
        };
    }
}
