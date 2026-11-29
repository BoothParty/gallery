<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class NotionPageSearchController extends Controller
{
    public function __invoke(Request $request, NotionPages $notionPages): JsonResponse
    {
        abort_if(blank(config('services.notion.token')), 404);

        try {
            $pages = $notionPages->search($request->string('search')->toString(), $request->boolean('upcoming'));
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Notion is unreachable'], 503);
        }

        return response()->json(array_map(fn (NotionPage $page): array => $page->toArray(), $pages));
    }
}
