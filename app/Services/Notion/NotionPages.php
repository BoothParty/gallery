<?php

namespace App\Services\Notion;

use Carbon\CarbonImmutable;
use Notion\Databases\Database;
use Notion\Databases\Properties\Title;
use Notion\Databases\Query;
use Notion\Databases\Query\CompoundFilter;
use Notion\Databases\Query\DateFilter;
use Notion\Databases\Query\Sort;
use Notion\Databases\Query\StatusFilter;
use Notion\Databases\Query\TextFilter;
use Notion\Notion;
use Notion\Pages\Page;
use Notion\Pages\Properties\Date;
use Notion\Pages\Properties\Email;
use Notion\Pages\Properties\Formula;
use Notion\Pages\Properties\MultiSelect;
use Notion\Pages\Properties\RichTextProperty;
use Notion\Pages\Properties\Select;
use Notion\Pages\Properties\Status;
use RuntimeException;

class NotionPages
{
    private const PAGE_SIZE = 10;

    /** The « complete » group of the status: rentals no contract is sent for any more. */
    private const CLOSED_STATUSES = ['Sans suite', 'Plus disponible', 'Payé', 'Annulé'];

    /** Options the package line of the recap already tells: the base pack and the printing itself. */
    private const PACKAGE_OPTIONS = ['Pack de base', 'Impression'];

    private const PRINT_TIER = '/^\d+ tirages$/';

    public function __construct(
        private readonly Notion $notion,
    ) {}

    /**
     * Pages of the configured database whose title contains the query, most
     * recent first; an empty query lists the past pages.
     *
     * Upcoming, only the pages dated today or later and not closed are
     * searched, soonest first: the rentals a contract may still be sent for.
     *
     * @return list<NotionPage>
     */
    public function search(string $query, bool $upcoming = false): array
    {
        $database = $this->notion->databases()->find($this->databaseId());
        $dateProperty = $this->property('date');
        $titleFilter = trim($query) === '' ? null : TextFilter::property($this->titleProperty($database))->contains(trim($query));

        if ($upcoming) {
            $filter = CompoundFilter::and(
                DateFilter::property($dateProperty)->onOrAfter(CarbonImmutable::today()->format('Y-m-d')),
                ...array_map(fn (string $status) => StatusFilter::property($this->property('status'))->doesNotEqual($status), self::CLOSED_STATUSES),
                ...array_filter([$titleFilter]),
            );
        } else {
            $filter = $titleFilter ?? DateFilter::property($dateProperty)->onOrBefore(CarbonImmutable::today()->format('Y-m-d'));
        }

        $result = $this->notion->databases()->query(
            $database,
            Query::create()
                ->changeFilter($filter)
                ->changeSorts($upcoming ? Sort::property($dateProperty)->ascending() : Sort::property($dateProperty)->descending())
                ->changePageSize(self::PAGE_SIZE),
        );

        return array_map($this->toNotionPage(...), $result->pages);
    }

    /**
     * @throws RuntimeException when the page belongs to another database.
     */
    public function find(string $pageId): NotionPage
    {
        return $this->toNotionPage($this->page($pageId));
    }

    /**
     * What the client is shown of their rental on the signing page: the day,
     * the booth offer, whether prints are included, and the other options.
     * What the page does not hold is left empty.
     *
     * @return array{date: ?string, offer: ?string, printing: bool, prints: ?int, options: list<string>}
     *
     * @throws RuntimeException when the page belongs to another database.
     */
    public function rental(string $pageId): array
    {
        $properties = $this->page($pageId)->properties()->getAll();
        $date = $properties[$this->property('date')] ?? null;
        $offer = $properties[$this->property('offer')] ?? null;
        $prints = $properties[$this->property('prints')] ?? null;
        $prints = $prints instanceof Formula ? (int) $prints->number : 0;
        $options = $properties[$this->property('options')] ?? null;
        $options = $options instanceof MultiSelect ? array_values(array_filter(array_map(fn ($option): ?string => $option->name, $options->options))) : [];
        $isPrintTier = fn (string $option): bool => preg_match(self::PRINT_TIER, $option) === 1;

        return [
            'date' => $date instanceof Date ? $date->start()?->format('Y-m-d') : null,
            'offer' => $offer instanceof Select ? $offer->option?->name : null,
            'printing' => in_array('Impression', $options, true) || array_filter($options, $isPrintTier) !== [],
            'prints' => $prints > 0 ? $prints : null,
            'options' => array_values(array_filter($options, fn (string $option): bool => ! in_array($option, self::PACKAGE_OPTIONS, true) && ! $isPrintTier($option))),
        ];
    }

    /**
     * @throws RuntimeException when the page belongs to another database.
     */
    private function page(string $pageId): Page
    {
        $page = $this->notion->pages()->find($pageId);

        if (! $page->parent->isDatabase()
            || $this->normalise((string) $page->parent->id) !== $this->normalise($this->databaseId())) {
            throw new RuntimeException('The Notion page does not belong to the configured database.');
        }

        return $page;
    }

    /**
     * The title of a rental holds the client's last name, so the client is
     * named by the first name column followed by the title.
     */
    private function toNotionPage(Page $page): NotionPage
    {
        $properties = $page->properties()->getAll();
        $title = trim($page->title()?->toString() ?? '');
        $date = $properties[$this->property('date')] ?? null;
        $status = $properties[$this->property('status')] ?? null;
        $firstName = $properties[$this->property('first_name')] ?? null;
        $email = $properties[$this->property('email')] ?? null;
        $start = $date instanceof Date ? $date->start() : null;
        $clientName = trim(($firstName instanceof RichTextProperty ? trim($firstName->toString()) : '').' '.$title);

        return new NotionPage(
            id: $page->id,
            title: $title === '' ? 'Untitled' : $title,
            url: $page->url,
            date: $start === null ? null : CarbonImmutable::instance($start),
            status: $status instanceof Status ? $status->option?->name : null,
            clientName: $clientName === '' ? null : $clientName,
            clientEmail: $email instanceof Email ? $email->email : null,
        );
    }

    private function normalise(string $id): string
    {
        return strtolower(str_replace('-', '', $id));
    }

    private function databaseId(): string
    {
        $databaseId = config('services.notion.database_id');

        if (! is_string($databaseId) || $databaseId === '') {
            throw new RuntimeException('Notion requires NOTION_DATABASE_ID to be set.');
        }

        return $databaseId;
    }

    /**
     * Every Notion database has exactly one title column, so its name is read
     * from the schema rather than trusted to the configuration.
     */
    private function titleProperty(Database $database): string
    {
        foreach ($database->properties()->getAll() as $property) {
            if ($property instanceof Title) {
                return $property->metadata()->name;
            }
        }

        throw new RuntimeException('The Notion database has no title property.');
    }

    private function property(string $key): string
    {
        return (string) config("services.notion.properties.{$key}");
    }
}
