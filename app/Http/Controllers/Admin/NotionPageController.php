<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ResolvesNotionPages;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateNotionPageRequest;
use App\Models\Contract;
use App\Models\FrameLink;
use App\Models\Party;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/**
 * Links a model using HasNotionPage to its Notion page from whichever admin
 * list the dialog was opened on: one action per linkable model.
 */
class NotionPageController extends Controller
{
    use ResolvesNotionPages;

    /** Parties, transfers included. */
    public function party(UpdateNotionPageRequest $request, Party $party): RedirectResponse
    {
        return $this->link($request, $party);
    }

    public function contract(UpdateNotionPageRequest $request, Contract $contract): RedirectResponse
    {
        return $this->link($request, $contract);
    }

    public function frameLink(UpdateNotionPageRequest $request, FrameLink $frameLink): RedirectResponse
    {
        return $this->link($request, $frameLink);
    }

    /**
     * @param  Party|Contract|FrameLink  $notionable
     */
    private function link(UpdateNotionPageRequest $request, Model $notionable): RedirectResponse
    {
        abort_unless(filled(config('services.notion.token')), 404);

        $page = $this->resolveNotionPage($request->validated('page_id'), 'page_id');

        if ($page === null) {
            $notionable->unlinkNotionPage();
        } else {
            $notionable->linkNotionPage($page);
        }

        return back();
    }
}
