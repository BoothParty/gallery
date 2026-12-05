<?php

namespace App\Models;

use App\Enums\FrameOptionKind;
use App\Enums\FrameStatus;
use Database\Factories\FrameOptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One value of a list frames are classified by: an event, a colour (with the
 * hex code of its swatch) or a theme. Each list is shown in the order of its
 * positions.
 *
 * @property FrameOptionKind $kind
 * @property string $label
 * @property string|null $hex
 * @property int $position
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
     * Restrict a query to one list, in its order.
     *
     * @param  Builder<FrameOption>  $query
     */
    public function scopeOfKind(Builder $query, FrameOptionKind $kind): void
    {
        $query->where('kind', $kind)->orderBy('position');
    }

    /**
     * One list of options, in its order, as the screens show it; colours come
     * with their hex code.
     *
     * @return list<array{id: int, label: string, hex?: string}>
     */
    public static function listOf(FrameOptionKind $kind): array
    {
        return self::query()->ofKind($kind)->get()
            ->map(fn (FrameOption $option): array => [
                'id' => $option->id,
                'label' => $option->label,
                ...($kind === FrameOptionKind::Color ? ['hex' => $option->hex] : []),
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
     * @param  list<array{id?: int|null, label: string, hex?: string|null}>  $options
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

            foreach ($options as $position => $option) {
                self::query()->updateOrCreate(
                    ['id' => $option['id'] ?? null, 'kind' => $kind],
                    ['label' => trim($option['label']), 'hex' => $kind === FrameOptionKind::Color ? $option['hex'] : null, 'position' => $position],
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
