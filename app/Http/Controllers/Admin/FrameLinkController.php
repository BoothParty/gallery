<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ResolvesNotionPages;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFrameLinkRequest;
use App\Http\Requests\UpdateFrameLinkRequest;
use App\Models\FrameLink;
use App\Services\AdminDashboardDataService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FrameLinkController extends Controller
{
    use ResolvesNotionPages;

    public function index(AdminDashboardDataService $adminDashboardDataService): Response
    {
        return Inertia::render('admin/frame-links/index', [
            ...$adminDashboardDataService->sidebarData(),
            'rows' => FrameLink::query()->with('notionLink')->withCount('favoriteFrames')->latest()->latest('id')->get()
                ->map(fn (FrameLink $link): array => [
                    'id' => $link->id,
                    'client_name' => $link->client_name,
                    'client_email' => $link->client_email,
                    'orientation' => $link->orientation->value,
                    'views' => $link->views,
                    'favorites' => $link->favorite_frames_count,
                    'last_visited_at' => $link->last_visited_at?->toIso8601String(),
                    'created_at' => $link->created_at?->toIso8601String(),
                    'public_url' => $link->publicUrl(),
                    'notion_link' => $link->notionLinkData(),
                ]),
            'notion_enabled' => filled(config('services.notion.token')),
        ]);
    }

    /**
     * The Notion page is read before the link is created, so a page that
     * cannot be found leaves nothing behind.
     */
    public function store(StoreFrameLinkRequest $request): RedirectResponse
    {
        $notionPage = $this->resolveNotionPage($request->validated('notion_page_id'), 'notion_page_id');

        $link = FrameLink::query()->create($request->safe()->except('notion_page_id'));

        if ($notionPage !== null) {
            $link->linkNotionPage($notionPage);
        }

        return to_route('admin.frame-links.index');
    }

    public function update(UpdateFrameLinkRequest $request, FrameLink $frameLink): RedirectResponse
    {
        $frameLink->update($request->validated());

        return to_route('admin.frame-links.index');
    }
}
