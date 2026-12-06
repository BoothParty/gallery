<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The events, colours and themes of frames leave their enums for a table
 * admins edit. The values of the enums are written here, since the enums are
 * gone: the migration creates them, points the frames at them, then drops the
 * old columns. Rolled back, a value created since, unknown to the enums,
 * becomes null. A category entry that is not text is skipped: MySQL commits
 * each schema change, so a failure halfway would leave the tables
 * half-migrated.
 */
return new class extends Migration
{
    /**
     * Old value => [label, hex], per kind, in their order.
     *
     * @var array<string, array<string, array{string, string|null}>>
     */
    private const array OPTIONS = [
        'category' => [
            'wedding' => ['Wedding', null],
            'birthday' => ['Birthday', null],
            'baptism' => ['Baptism', null],
            'corporate' => ['Corporate', null],
            'party' => ['Party', null],
            'holidays' => ['Holidays', null],
        ],
        'color' => [
            'creme' => ['Cream & gold', '#d9c49e'],
            'sauge' => ['Sage green', '#8a9b7a'],
            'rose' => ['Dusty pink', '#e2b4ab'],
            'terracotta' => ['Terracotta', '#c0643c'],
            'bleu' => ['Blue', '#7f9fc0'],
            'blanc' => ['Black & white', '#171512'],
            'nuit' => ['Night & gold', '#2b3142'],
            'sapin' => ['Fir green', '#24453a'],
            'pop' => ['Pop yellow', '#f2c94c'],
            'disco' => ['Neon', '#e66bb4'],
        ],
        'theme' => [
            'boheme' => ['Boho & nature', null],
            'elegant' => ['Elegant & classic', null],
            'festif' => ['Festive & colourful', null],
            'minimal' => ['Minimalist', null],
            'nuit' => ['Night & glitter', null],
        ],
    ];

    public function up(): void
    {
        Schema::create('frame_options', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('label', 60);
            $table->char('hex', 7)->nullable();
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->index(['kind', 'position']);
        });

        Schema::create('frame_category', function (Blueprint $table) {
            $table->foreignId('frame_id')->constrained()->cascadeOnDelete();
            $table->foreignId('frame_option_id')->constrained()->cascadeOnDelete();

            $table->primary(['frame_id', 'frame_option_id']);
        });

        Schema::table('frames', function (Blueprint $table) {
            $table->foreignId('color_id')->nullable()->after('height')->constrained('frame_options')->nullOnDelete();
            $table->foreignId('theme_id')->nullable()->after('color_id')->constrained('frame_options')->nullOnDelete();
        });

        $ids = $this->createOptions();

        foreach (DB::table('frames')->orderBy('id')->get(['id', 'categories', 'color', 'theme']) as $frame) {
            DB::table('frames')->where('id', $frame->id)->update([
                'color_id' => $frame->color === null ? null : $ids['color'][$frame->color] ?? null,
                'theme_id' => $frame->theme === null ? null : $ids['theme'][$frame->theme] ?? null,
            ]);

            DB::table('frame_category')->insert(collect(json_decode($frame->categories ?? '[]', true))
                ->map(fn (mixed $category) => is_string($category) ? $ids['category'][$category] ?? null : null)
                ->filter()
                ->unique()
                ->map(fn (int $optionId) => ['frame_id' => $frame->id, 'frame_option_id' => $optionId])
                ->values()
                ->all());
        }

        Schema::table('frames', function (Blueprint $table) {
            $table->dropIndex(['color']);
            $table->dropIndex(['theme']);
            $table->dropColumn(['categories', 'color', 'theme']);
        });
    }

    public function down(): void
    {
        Schema::table('frames', function (Blueprint $table) {
            $table->json('categories')->nullable()->after('height');
            $table->string('color')->nullable()->index()->after('categories');
            $table->string('theme')->nullable()->index()->after('color');
        });

        $oldValues = $this->oldValuesByOptionId();
        $categories = DB::table('frame_category')
            ->join('frame_options', 'frame_options.id', '=', 'frame_category.frame_option_id')
            ->orderBy('frame_options.position')
            ->get(['frame_category.frame_id', 'frame_category.frame_option_id'])
            ->groupBy('frame_id');

        foreach (DB::table('frames')->orderBy('id')->get(['id', 'color_id', 'theme_id']) as $frame) {
            DB::table('frames')->where('id', $frame->id)->update([
                'categories' => json_encode(($categories[$frame->id] ?? collect())
                    ->map(fn (object $category) => $oldValues[$category->frame_option_id] ?? null)
                    ->filter()
                    ->values()
                    ->all()),
                'color' => $frame->color_id === null ? null : $oldValues[$frame->color_id] ?? null,
                'theme' => $frame->theme_id === null ? null : $oldValues[$frame->theme_id] ?? null,
            ]);
        }

        Schema::table('frames', function (Blueprint $table) {
            $table->json('categories')->nullable(false)->change();
            $table->dropConstrainedForeignId('color_id');
            $table->dropConstrainedForeignId('theme_id');
        });

        Schema::dropIfExists('frame_category');
        Schema::dropIfExists('frame_options');
    }

    /**
     * Create the values of the enums, and give their ids by old value.
     *
     * @return array<string, array<string, int>>
     */
    private function createOptions(): array
    {
        $ids = [];

        foreach (self::OPTIONS as $kind => $options) {
            foreach (array_keys($options) as $position => $oldValue) {
                [$label, $hex] = $options[$oldValue];

                $ids[$kind][$oldValue] = DB::table('frame_options')->insertGetId([
                    'kind' => $kind,
                    'label' => $label,
                    'hex' => $hex,
                    'position' => $position,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $ids;
    }

    /**
     * The old value of each option whose label is still one of the enums',
     * by option id.
     *
     * @return array<int, string>
     */
    private function oldValuesByOptionId(): array
    {
        $oldValues = [];

        foreach (DB::table('frame_options')->get(['id', 'kind', 'label']) as $option) {
            foreach (self::OPTIONS[$option->kind] ?? [] as $oldValue => [$label]) {
                if ($label === $option->label) {
                    $oldValues[$option->id] = $oldValue;
                }
            }
        }

        return $oldValues;
    }
};
