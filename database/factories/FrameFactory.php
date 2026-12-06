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
     * Canva, waiting for review (with a category, a colour and a theme, see
     * `configure()`).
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
            'canva_design_id' => $designId,
            'canva_title' => $title,
            'canva_edit_url' => "https://www.canva.com/design/{$designId}/edit",
            'canva_updated_at' => now()->subDays(3),
        ];
    }

    /**
     * A created frame gets one category, one colour and one theme taken among
     * the default options; `withCategories()`, `withColors()`,
     * `withThemes()` and `unclassified()` replace them.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Frame $frame) {
            foreach (FrameOptionKind::cases() as $kind) {
                $frame->options($kind)->attach($this->randomDefault($kind));
            }
        });
    }

    /**
     * As found in Canva: no category, no colour and no theme yet.
     */
    public function unclassified(): static
    {
        return $this->afterCreating(function (Frame $frame) {
            foreach (FrameOptionKind::cases() as $kind) {
                $this->syncOptions($frame, $kind, []);
            }
        });
    }

    /**
     * In exactly these categories, by label, none without labels. An option
     * missing from the list is created.
     */
    public function withCategories(string ...$labels): static
    {
        return $this->withOptions(FrameOptionKind::Category, $labels);
    }

    /**
     * In exactly these colours, by label. A colour missing from the list is
     * created, with its default hex or a grey one.
     */
    public function withColors(string ...$labels): static
    {
        return $this->withOptions(FrameOptionKind::Color, $labels);
    }

    /**
     * In exactly these themes, by label. A theme missing from the list is
     * created.
     */
    public function withThemes(string ...$labels): static
    {
        return $this->withOptions(FrameOptionKind::Theme, $labels);
    }

    /**
     * @param  list<string>  $labels
     */
    private function withOptions(FrameOptionKind $kind, array $labels): static
    {
        return $this->afterCreating(function (Frame $frame) use ($kind, $labels) {
            $this->syncOptions($frame, $kind, array_map(fn (string $label) => $this->option($kind, $label)->id, $labels));
        });
    }

    /**
     * Give the frame exactly these options of a list, leaving the other
     * lists alone, which `sync()` on the relation would not.
     *
     * @param  list<int>  $optionIds
     */
    private function syncOptions(Frame $frame, FrameOptionKind $kind, array $optionIds): void
    {
        $options = $frame->options($kind);
        $options->detach($options->pluck('frame_options.id')->all());
        $options->attach($optionIds);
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
