<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ConnectedApps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ConnectedAppController extends Controller
{
    /**
     * The list sits in the account menu, hence on whichever admin page the
     * user is.
     */
    public function destroy(Request $request, ConnectedApps $connectedApps, string $clientId): RedirectResponse
    {
        $connectedApps->revoke($request->user(), $clientId);

        return back(fallback: route('admin.parties.index'));
    }
}
