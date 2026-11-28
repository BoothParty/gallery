<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;
use Illuminate\Validation\ValidationException;
use Throwable;

trait ResolvesNotionPages
{
    /**
     * The Notion page picked in a form, read back from Notion rather than
     * trusted from the browser. None without a page id or a Notion token.
     *
     * @throws ValidationException when Notion cannot return the page.
     */
    protected function resolveNotionPage(?string $pageId, string $attribute): ?NotionPage
    {
        if ($pageId === null || blank(config('services.notion.token'))) {
            return null;
        }

        try {
            return app(NotionPages::class)->find($pageId);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([$attribute => 'This Notion page could not be found.']);
        }
    }
}
