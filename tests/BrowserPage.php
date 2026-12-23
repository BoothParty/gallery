<?php

declare(strict_types=1);

namespace Tests;

use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\PendingAwaitablePage;
use Pest\Browser\Playwright\Client;
use Pest\Browser\Playwright\Playwright;
use RuntimeException;

/**
 * A browser page whose clicks are sent to Playwright exactly once.
 *
 * The browser plugin wraps every call in a retry loop that gives Playwright one
 * second per attempt. That is fine for assertions, but a click that lands just
 * after its second is up is reported as a timeout even though the browser
 * handled it: the retries then hit a page where the click already happened —
 * a modal covering the row, a submitted form whose button is gone — so they can
 * never succeed and the test fails on a click that actually worked. Clicking
 * once with the full timeout lets Playwright do the waiting it already knows
 * how to do.
 */
final class BrowserPage
{
    public function __construct(private readonly PendingAwaitablePage $page)
    {
        //
    }

    /**
     * Click the element matching the given selector, without retrying.
     */
    public function click(string $selector): self
    {
        /*
         * The retried assertion rides out the page load, which visit() and
         * navigate() do not wait for: a click sent mid-navigation dies with its
         * execution context.
         */
        $this->page->assertPresent($selector);

        $timeout = Playwright::timeout();

        /*
         * The plugin skips its retry loop when the timeout is one second or
         * less, so the click itself still gets the whole budget.
         */
        Playwright::setTimeout(1_000);

        try {
            Playwright::usingTimeout($timeout, fn () => $this->page->click($selector));
        } finally {
            Playwright::setTimeout($timeout);
        }

        return $this;
    }

    /**
     * Drag the element matching one selector onto the one matching another,
     * the way a hand does: in several moves, then a pause over the target
     * before letting go.
     *
     * dnd-kit only learns what is under the pointer two renders after a
     * move. Playwright's drag lets go right after its last move, and Firefox
     * and WebKit handle that release before React rendered: the item lands
     * where the pointer was a few moves earlier. The plugin exposes neither
     * the mouse nor the page's channel, hence the bound closure.
     */
    public function drag(string $from, string $to): self
    {
        $this->page->assertPresent($from);
        $this->page->assertPresent($to);

        $page = $this->page->page();
        $source = $page->locator($from);
        $target = $page->locator($to);

        /*
         * The target may still be below the fold, or moving while its dialog
         * opens. Letting go outside the viewport sends no event to the page,
         * and the drag would never end.
         */
        $this->settle();
        $target->scrollIntoViewIfNeeded();
        $this->settle();
        $source->hover();
        $this->settle();
        ['x' => $x, 'y' => $y, 'width' => $width, 'height' => $height] = $target->boundingBox()
            ?? throw new RuntimeException("[{$to}] is not visible.");

        $guid = (fn (): string => $this->guid)->call($page);
        $mouse = fn (string $method, array $params = []) => iterator_to_array(Client::instance()->execute($guid, $method, $params));

        $mouse('mouseDown');
        $mouse('mouseMove', ['x' => $x + $width / 2, 'y' => $y + $height / 2, 'steps' => 12]);
        $this->settle();
        $mouse('mouseUp');

        return $this;
    }

    /**
     * Wait until a drag stopped moving things around: for ten frames in a row,
     * and at least 200 ms, neither what dnd-kit announces nor the place of the
     * pages and targets changed.
     *
     * A fixed pause is not enough: the keyboard scrolls smoothly to the next
     * target, and a loaded runner takes its time to render.
     */
    public function settle(): self
    {
        $this->page->script(<<<'JS'
            () => new Promise((resolve) => {
                const start = performance.now();
                const snapshot = () => JSON.stringify([
                    [...document.querySelectorAll('[id^=DndLiveRegion]')].map((region) => region.textContent),
                    [...document.querySelectorAll('[data-drop], [data-cell], [data-page-tile], [data-option-row]')].map((element) => {
                        const { x, y } = element.getBoundingClientRect();
                        return [Math.round(x), Math.round(y)];
                    }),
                ]);
                let last = snapshot();
                let still = 0;
                const check = () => {
                    const current = snapshot();
                    still = current === last ? still + 1 : 0;
                    last = current;
                    const elapsed = performance.now() - start;
                    if ((still >= 10 && elapsed >= 200) || elapsed > 5000) {
                        resolve(true);
                    } else {
                        requestAnimationFrame(check);
                    }
                };
                requestAnimationFrame(check);
            })
            JS);

        return $this;
    }

    /**
     * Forward every other call to the underlying page.
     *
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        $result = $this->page->{$name}(...$arguments);

        return $result instanceof PendingAwaitablePage || $result instanceof AwaitableWebpage
            ? $this
            : $result;
    }
}
