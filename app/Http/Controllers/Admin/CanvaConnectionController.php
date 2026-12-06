<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\CanvaDisconnected;
use App\Exceptions\CanvaRateLimited;
use App\Http\Controllers\Controller;
use App\Models\CanvaConnection;
use App\Services\Canva;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Connects the app to the Canva account that holds the frames folder, with
 * OAuth's authorization code flow and PKCE.
 */
class CanvaConnectionController extends Controller
{
    public function connect(Request $request, Canva $canva): RedirectResponse
    {
        $this->ensureConfigured();

        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put(['canva.state' => $state, 'canva.verifier' => $verifier]);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return redirect()->away($canva->authorizeUrl($state, $challenge));
    }

    public function callback(Request $request, Canva $canva): RedirectResponse
    {
        $this->ensureConfigured();

        $state = $request->session()->pull('canva.state');
        $verifier = $request->session()->pull('canva.verifier');

        $code = $request->query('code');

        if ($request->filled('error') || ! is_string($code) || $code === '' || ! $state || ! hash_equals($state, (string) $request->query('state'))) {
            return $this->backWithError('Canva was not connected.');
        }

        try {
            $canva->connect($code, $verifier, $request->user());
        } catch (CanvaDisconnected) {
            return $this->backWithError('Canva turned the connection down. Try again.');
        } catch (CanvaRateLimited|RequestException|ConnectionException) {
            return $this->backWithError('Canva is not answering. Try again in a moment.');
        }

        return to_route('admin.frames.index');
    }

    public function destroy(): RedirectResponse
    {
        $this->ensureConfigured();

        CanvaConnection::query()->delete();

        return to_route('admin.frames.index');
    }

    private function ensureConfigured(): void
    {
        abort_if(blank(config('services.canva.client_id')), 404);
    }

    private function backWithError(string $message): RedirectResponse
    {
        Inertia::flash('canva_error', $message);

        return to_route('admin.frames.index');
    }
}
