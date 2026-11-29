<?php

namespace App\Models\Concerns;

use App\Models\NotionLink;
use App\Services\Notion\NotionPage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Str;

trait HasNotionPage
{
    public static function bootHasNotionPage(): void
    {
        static::deleted(fn (Model $model): mixed => $model->notionLink()->delete());
    }

    /**
     * @return MorphOne<NotionLink, $this>
     */
    public function notionLink(): MorphOne
    {
        return $this->morphOne(NotionLink::class, 'notionable');
    }

    public function linkNotionPage(NotionPage $page): NotionLink
    {
        $link = $this->notionLink()->updateOrCreate([], [
            'page_id' => $page->id,
            'title' => Str::limit($page->title, 255, ''),
            'url' => $page->url,
        ]);
        $this->setRelation('notionLink', $link);

        return $link;
    }

    public function unlinkNotionPage(): void
    {
        $this->notionLink()->delete();
        $this->unsetRelation('notionLink');
    }

    /**
     * Title of the dialog that links this model to its Notion page.
     */
    abstract public function notionLinkTitle(): string;

    /**
     * Sentence telling which Notion page this model belongs to, shown under
     * the title of that dialog.
     */
    abstract public function notionLinkDescription(): string;

    /**
     * What the linking dialog needs, so any page listing linkable models can
     * hand it over as is.
     *
     * @return array{title: string, description: string, page: array{id: string, title: string, url: string, date: string|null, status: string|null}|null}
     */
    public function notionLinkData(): array
    {
        return [
            'title' => $this->notionLinkTitle(),
            'description' => $this->notionLinkDescription(),
            'page' => $this->notionLink?->toNotionPage()->toArray(),
        ];
    }
}
