<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PartyActivityType;
use App\Enums\PartyKind;
use App\Http\Controllers\Concerns\ResolvesNotionPages;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransferRequest;
use App\Models\Party;
use App\Services\AdminDashboardDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TransferController extends Controller
{
    use ResolvesNotionPages;

    public function index(AdminDashboardDataService $adminDashboardDataService): Response
    {
        return Inertia::render('admin/transfers/index', [
            ...$adminDashboardDataService->sidebarData(),
            'rows' => Party::query()
                ->where('kind', PartyKind::Transfer)
                ->withPicturesSummary()
                ->with('notionLink')
                ->withCount(['activities as downloads_count' => fn ($activities) => $activities->where('type', PartyActivityType::PicturesDownloaded)])
                ->latest()
                ->latest('id')
                ->get()
                ->map(fn (Party $transfer): array => [
                    'id' => $transfer->id,
                    'name' => $transfer->name,
                    'display_name' => $transfer->display_name,
                    ...$transfer->picturesSummary(),
                    'downloads_count' => $transfer->downloads_count,
                    'expire_at' => $transfer->expire_at?->toIso8601String(),
                    'created_at' => $transfer->created_at?->toIso8601String(),
                    'public_url' => $transfer->publicUrl(),
                    'notion_link' => $transfer->notionLinkData(),
                ]),
            'notion_enabled' => filled(config('services.notion.token')),
        ]);
    }

    /**
     * Answered in JSON rather than by a redirect: the dialog that calls it goes
     * straight on to post the folder's pictures to the returned upload URL.
     *
     * The Notion page is read before the transfer is created, so a page that
     * cannot be found leaves nothing behind.
     */
    public function store(StoreTransferRequest $request): JsonResponse
    {
        $notionPage = $this->resolveNotionPage($request->validated('notion_page_id'), 'notion_page_id');

        $transfer = Party::query()->create([
            ...$request->safe()->except('notion_page_id'),
            'kind' => PartyKind::Transfer,
            'name' => (string) Str::uuid(),
        ]);

        if ($notionPage !== null) {
            $transfer->linkNotionPage($notionPage);
        }

        return response()->json([
            'name' => $transfer->name,
            'public_url' => $transfer->publicUrl(),
            'upload_url' => route('party.dashboard.pictures.store', $transfer),
        ], 201);
    }

    public function destroy(Party $transfer): RedirectResponse
    {
        abort_unless($transfer->isTransfer(), 404);

        $transfer->delete();

        return to_route('admin.transfers.index');
    }
}
