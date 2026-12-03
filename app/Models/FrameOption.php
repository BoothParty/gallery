<?php

namespace App\Models;

use App\Enums\FrameOptionKind;
use Database\Factories\FrameOptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
}
