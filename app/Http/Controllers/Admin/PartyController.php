<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PartyActivityType;
use App\Enums\PartyKind;
use App\Http\Controllers\Concerns\ResolvesNotionPages;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkStorePartiesRequest;
use App\Http\Requests\StoreAdminPartyRequest;
use App\Http\Requests\UpdateAdminPartyRequest;
use App\Models\Party;
use App\Models\User;
use App\Services\AdminDashboardDataService;
use App\Services\PartyBannerStorage;
use App\Services\PartyPosterGenerator;
use App\Services\PartySources\PartySourceManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

class PartyController extends Controller
{
    use ResolvesNotionPages;

    /**
     * One row per party feeds both the table and the edit dialog. Dates go out
     * as absolute instants; the admin forms convert them to and from the
     * browser's local time for their datetime-local input.
     */
    public function index(
        Request $request,
        AdminDashboardDataService $adminDashboardDataService,
        PartySourceManager $partySourceManager,
    ): Response {
        $refreshSources = $request->boolean('refresh');

        return Inertia::render('admin/parties/index', [
            ...$adminDashboardDataService->sidebarData(),
            'users' => $this->userOptions(),
            'partyDomain' => config('party.domain'),
            'upcomingSourceEvents' => Inertia::defer(
                fn (): array => $partySourceManager->upcomingEvents($refreshSources)
            ),
            'rows' => Party::query()
                ->where('kind', PartyKind::Event)
                ->with(['user:id,name', 'notionLink'])
                ->withPicturesSummary()
                ->oldest('id')
                ->get()
                ->map(fn (Party $party): array => [
                    'id' => $party->id,
                    'name' => $party->name,
                    'display_name' => $party->display_name,
                    'description' => $party->description,
                    'user_id' => $party->user_id,
                    'owner' => $party->user?->name,
                    ...$party->picturesSummary(),
                    'expire_at' => $party->expire_at?->toIso8601String(),
                    'created_at' => $party->created_at?->toIso8601String(),
                    'banner_url' => $party->bannerUrl(),
                    'host_edit_url' => $party->hostEditUrl(),
                    'notion_link' => $party->notionLinkData(),
                ]),
            'notion_enabled' => filled(config('services.notion.token')),
        ]);
    }

    /**
     * The Notion page is read before the party is created, so a page that
     * cannot be found leaves nothing behind.
     */
    public function store(StoreAdminPartyRequest $request): RedirectResponse
    {
        $notionPage = $this->resolveNotionPage($request->validated('notion_page_id'), 'notion_page_id');
        $party = Party::query()->create($request->safe()->except('notion_page_id'));

        if ($notionPage !== null) {
            $party->linkNotionPage($notionPage);
        }

        return to_route('admin.parties.index');
    }

    public function bulkStore(BulkStorePartiesRequest $request, PartySourceManager $partySourceManager): RedirectResponse
    {
        $parties = $request->validated('parties');

        DB::transaction(function () use ($parties, $partySourceManager): void {
            foreach ($parties as $party) {
                $createdParty = Party::query()->create(['name' => $party['name']]);

                if (isset($party['source_event_id'])) {
                    $partySourceManager->linkImportedParty($createdParty, $party['source_event_id']);
                }
            }
        });

        return to_route('admin.parties.index');
    }

    /**
     * Stream the party's printable poster: the template with its QR code and
     * gallery address filled in.
     */
    public function poster(Party $party, PartyPosterGenerator $partyPosterGenerator): HttpResponse
    {
        return response($partyPosterGenerator->generate($party), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="'.$this->posterFilename($party).'"',
        ]);
    }

    /**
     * Stream the posters of several parties as a single ZIP archive, offered
     * right after a bulk creation since browsers block a burst of downloads.
     *
     * ponytail: posters render synchronously one after another, which holds
     * for a dozen parties; move to a queued job if batches grow much larger.
     */
    public function posters(Request $request, PartyPosterGenerator $partyPosterGenerator): StreamedResponse
    {
        $names = $request->validate([
            'parties' => ['required', 'array', 'min:1'],
            'parties.*' => ['required', 'string', 'distinct', 'exists:parties,name'],
        ])['parties'];

        $parties = Party::query()->whereIn('name', $names)->oldest('id')->get();

        return response()->stream(
            function () use ($parties, $partyPosterGenerator): void {
                set_time_limit(0);

                $zip = new ZipStream(
                    sendHttpHeaders: false,
                    defaultCompressionMethod: CompressionMethod::STORE,
                );

                foreach ($parties as $party) {
                    $zip->addFile($this->posterFilename($party), $partyPosterGenerator->generate($party));
                }

                $zip->finish();
            },
            200,
            [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment; filename="affiches.zip"',
                'X-Accel-Buffering' => 'no',
            ],
        );
    }

    /**
     * Fields missing from the request keep their stored value, so a partial
     * submission never wipes the metadata of a party.
     */
    public function update(
        UpdateAdminPartyRequest $request,
        Party $party,
        PartyBannerStorage $partyBannerStorage,
    ): RedirectResponse {
        $party->update(Arr::only(
            $request->validated(),
            ['name', 'user_id', 'expire_at', 'display_name', 'description'],
        ));

        $bannerChanged = $request->boolean('remove_banner') || $request->hasFile('banner');

        if ($request->boolean('remove_banner')) {
            $partyBannerStorage->remove($party);
        } elseif ($request->hasFile('banner')) {
            $partyBannerStorage->store($party, $request->file('banner'));
        }

        if ($bannerChanged || $party->wasChanged(['display_name', 'description'])) {
            $party->recordActivity(PartyActivityType::MetadataUpdated);
        }

        return to_route('admin.parties.index');
    }

    /**
     * Cut the party's current edit link and mint a new one.
     *
     * Host sessions already open survive, since they only carry a boolean.
     * That is acceptable: regeneration exists to kill a link that leaked to a
     * third party, not to evict a host from their own browser.
     */
    public function regenerateHostToken(Party $party): RedirectResponse
    {
        $party->forceFill(['host_token' => Str::random(48)])->save();

        return to_route('admin.parties.index');
    }

    public function destroy(Party $party): RedirectResponse
    {
        $party->delete();

        return to_route('admin.parties.index');
    }

    private function posterFilename(Party $party): string
    {
        return Str::slug($party->name).'-affiche.png';
    }

    /**
     * @return Collection<int, array{id: int, name: string}>
     */
    private function userOptions(): Collection
    {
        return User::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->values();
    }
}
