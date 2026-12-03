<?php

namespace App\Models;

use App\Enums\FrameOptionKind;
use App\Enums\FrameStatus;
use Database\Factories\FrameOptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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
     * Replace the list of a kind by these options, in this order: those with
     * an id are renamed, the others created, the ones left out deleted. A
     * published frame that loses what made it publishable goes back to
     * review.
     *
     * @param  list<array{id?: int|null, label: string, hex?: string|null}>  $options
     * @return int The number of frames sent back to review.
     */
    public static function saveList(FrameOptionKind $kind, array $options): int
    {
        return DB::transaction(function () use ($kind, $options) {
            $kept = array_filter(array_column($options, 'id'));
            $removed = self::query()->where('kind', $kind)->whereNotIn('id', $kept)->pluck('id');

            $affected = Frame::query()->with('categories')->where('status', FrameStatus::Published)->get()->filter(fn (Frame $frame) => match ($kind) {
                FrameOptionKind::Category => $frame->categories->pluck('id')->intersect($removed)->isNotEmpty(),
                FrameOptionKind::Color => $removed->contains($frame->color_id),
                FrameOptionKind::Theme => $removed->contains($frame->theme_id),
            });

            self::query()->whereIn('id', $removed)->delete();

            foreach ($options as $position => $option) {
                self::query()->updateOrCreate(
                    ['id' => $option['id'] ?? null, 'kind' => $kind],
                    ['label' => trim($option['label']), 'hex' => $kind === FrameOptionKind::Color ? $option['hex'] : null, 'position' => $position],
                );
            }

            return $affected
                ->each(fn (Frame $frame) => $frame->refresh()->load('categories'))
                ->reject(fn (Frame $frame) => $frame->canBePublished())
                ->each(fn (Frame $frame) => $frame->requeue())
                ->count();
        });
    }
}
