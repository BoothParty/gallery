<?php

namespace Database\Factories;

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FrameOption;
use App\Models\FramePage;
use Database\Seeders\FrameOptionSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Frame>
 */
class FrameFactory extends Factory
{
    /**
     * Define the model's default state: a portrait design just found in
     * Canva, waiting for review, with a colour and a theme taken among the
     * default options (and a category, see `configure()`).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $designId = 'DAG'.Str::random(8);
        $title = 'Cadre '.fake()->words(2, true);

        return [
            'name' => Str::ucfirst(fake()->words(2, true)),
            'status' => FrameStatus::Pending,
            'orientation' => FrameOrientation::Portrait,
            'width' => 1200,
            'height' => 1800,
            'color_id' => fn () => $this->randomDefault(FrameOptionKind::Color)->id,
            'theme_id' => fn () => $this->randomDefault(FrameOptionKind::Theme)->id,
            'canva_design_id' => $designId,
            'canva_title' => $title,
            'canva_edit_url' => "https://www.canva.com/design/{$designId}/edit",
            'canva_updated_at' => now()->subDays(3),
        ];
    }

    /**
     * A created frame gets one category taken among the default options;
     * `withCategories()` and `unclassified()` replace it.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Frame $frame) {
            $frame->categories()->attach($this->randomDefault(FrameOptionKind::Category));
        });
    }

    /**
     * As found in Canva: no category, no colour and no theme yet.
     */
    public function unclassified(): static
    {
        return $this->state(fn (array $attributes) => [
            'color_id' => null,
            'theme_id' => null,
        ])->afterCreating(function (Frame $frame) {
            $frame->categories()->detach();
        });
    }

    /**
     * In exactly these categories, by label, none without labels. An option
     * missing from the list is created.
     */
    public function withCategories(string ...$labels): static
    {
        return $this->afterCreating(function (Frame $frame) use ($labels) {
            $frame->categories()->sync(array_map(
                fn (string $label) => $this->option(FrameOptionKind::Category, $label)->id,
                $labels,
            ));
        });
    }

    /**
     * With this colour, by label. A colour missing from the list is created,
     * with its default hex or a grey one.
     */
    public function withColor(string $label): static
    {
        return $this->state(fn (array $attributes) => [
            'color_id' => $this->option(FrameOptionKind::Color, $label)->id,
        ]);
    }

    /**
     * With this theme, by label. A theme missing from the list is created.
     */
    public function withTheme(string $label): static
    {
        return $this->state(fn (array $attributes) => [
            'theme_id' => $this->option(FrameOptionKind::Theme, $label)->id,
        ]);
    }

    /**
     * In the library.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => FrameStatus::Published,
            'published_at' => now(),
        ]);
    }

    /**
     * Set aside.
     */
    public function ignored(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => FrameStatus::Ignored,
        ]);
    }

    /**
     * Hidden from clients.
     */
    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => [
            'hidden_at' => now(),
        ]);
    }

    /**
     * Printed sideways.
     */
    public function landscape(): static
    {
        return $this->state(fn (array $attributes) => [
            'orientation' => FrameOrientation::Landscape,
            'width' => 1800,
            'height' => 1200,
        ]);
    }

    /**
     * With two pages: the one-photo background, then the four-photo one.
     */
    public function withPages(): static
    {
        return $this->afterCreating(function (Frame $frame) {
            [$single, $quad] = FramePage::factory()->for($frame)->count(2)
                ->sequence(['position' => 0], ['position' => 1])
                ->create();

            $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $single);
            $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $quad);
        });
    }

    /**
     * One of the default options of a kind, at random.
     */
    private function randomDefault(FrameOptionKind $kind): FrameOption
    {
        return $this->option($kind, fake()->randomElement(array_keys(FrameOptionSeeder::DEFAULTS[$kind->value])));
    }

    /**
     * The option of a kind with this label, created after the last one of
     * its list when missing.
     */
    private function option(FrameOptionKind $kind, string $label): FrameOption
    {
        return FrameOption::query()->firstOrCreate(['kind' => $kind, 'label' => $label], [
            'hex' => $kind === FrameOptionKind::Color ? FrameOptionSeeder::DEFAULTS['color'][$label] ?? '#999999' : null,
            'position' => (FrameOption::query()->where('kind', $kind)->max('position') ?? -1) + 1,
        ]);
    }
}
