<?php

namespace App\Services\Notion;

use Carbon\CarbonImmutable;
use Notion\Databases\Database;
use Notion\Databases\Properties\Title;
use Notion\Databases\Query;
use Notion\Databases\Query\DateFilter;
use Notion\Databases\Query\Sort;
use Notion\Databases\Query\TextFilter;
use Notion\Notion;
use Notion\Pages\Page;
use Notion\Pages\Properties\Date;
use Notion\Pages\Properties\Status;
use RuntimeException;

class NotionPages
{
    private const PAGE_SIZE = 10;

    public function __construct(
        private readonly Notion $notion,
    ) {}

    /**
     * Pages of the configured database whose title contains the query, most
     * recent first; an empty query lists the past pages.
     *
     * @return list<NotionPage>
     */
    public function search(string $query): array
    {
        $database = $this->notion->databases()->find($this->databaseId());
        $dateProperty = $this->property('date');

        $filter = trim($query) === ''
            ? DateFilter::property($dateProperty)->onOrBefore(CarbonImmutable::today()->format('Y-m-d'))
            : TextFilter::property($this->titleProperty($database))->contains(trim($query));

        $result = $this->notion->databases()->query(
            $database,
            Query::create()
                ->changeFilter($filter)
                ->changeSorts(Sort::property($dateProperty)->descending())
                ->changePageSize(self::PAGE_SIZE),
        );

        return array_map($this->toNotionPage(...), $result->pages);
    }

    /**
     * @throws RuntimeException when the page belongs to another database.
     */
    public function find(string $pageId): NotionPage
    {
        $page = $this->notion->pages()->find($pageId);

        if (! $page->parent->isDatabase()
            || $this->normalise((string) $page->parent->id) !== $this->normalise($this->databaseId())) {
            throw new RuntimeException('The Notion page does not belong to the configured database.');
        }

        return $this->toNotionPage($page);
    }

    private function toNotionPage(Page $page): NotionPage
    {
        $properties = $page->properties()->getAll();
        $title = trim($page->title()?->toString() ?? '');
        $date = $properties[$this->property('date')] ?? null;
        $status = $properties[$this->property('status')] ?? null;
        $start = $date instanceof Date ? $date->start() : null;

        return new NotionPage(
            id: $page->id,
            title: $title === '' ? 'Untitled' : $title,
            url: $page->url,
            date: $start === null ? null : CarbonImmutable::instance($start),
            status: $status instanceof Status ? $status->option?->name : null,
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
