<?php

namespace App\Services;

use App\Exceptions\CanvaDisconnected;
use App\Exceptions\CanvaRateLimited;
use App\Models\CanvaConnection;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\LazyCollection;

/**
 * Every call to Canva's Connect API goes through here: the OAuth handshake,
 * then the calls the frames sync needs.
 */
class Canva
{
    public const string AUTHORIZE_URL = 'https://www.canva.com/api/oauth/authorize';

    public const string API_URL = 'https://api.canva.com/rest/v1';

    public const string SCOPES = 'folder:read folder:write design:meta:read design:content:read design:content:write';

    /**
     * Whether the app has a Canva client id: without one, the frames screen
     * offers neither connection nor sync.
     */
    public static function isConfigured(): bool
    {
        return filled(config('services.canva.client_id'));
    }

    /**
     * Where Canva asks the admin to let the app read the frames folder.
     */
    public function authorizeUrl(string $state, string $codeChallenge): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => config('services.canva.client_id'),
            'response_type' => 'code',
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'scope' => self::SCOPES,
            'state' => $state,
            'redirect_uri' => route('admin.canva.callback'),
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    /**
     * Trade the code Canva sent back for tokens, replacing any earlier
     * connection.
     *
     * @throws CanvaDisconnected when Canva turns the code down.
     */
    public function connect(string $code, string $codeVerifier, User $user): CanvaConnection
    {
        $tokens = $this->requestTokens([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $codeVerifier,
            'redirect_uri' => route('admin.canva.callback'),
        ]);

        return DB::transaction(function () use ($tokens, $user) {
            CanvaConnection::query()->delete();

            return CanvaConnection::create([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_at' => now()->addSeconds($tokens['expires_in']),
                'user_id' => $user->id,
            ]);
        });
    }

    /**
     * A usable access token, refreshed when it expires within five minutes.
     *
     * @throws CanvaDisconnected when there is no connection or Canva no longer accepts it.
     */
    public function accessToken(): string
    {
        $connection = CanvaConnection::current() ?? throw new CanvaDisconnected('Canva is not connected.');

        if ($connection->expires_at->isAfter(now()->addMinutes(5))) {
            return $connection->access_token;
        }

        return $this->refresh();
    }

    /**
     * The designs placed straight in a folder, most recently modified first.
     * Each item is Canva's `design` object: id, title, urls, thumbnail,
     * updated_at, page_count.
     *
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function folderDesigns(string $folderId): LazyCollection
    {
        return LazyCollection::make(function () use ($folderId) {
            $continuation = null;

            do {
                $page = $this->call('get', "/folders/{$folderId}/items", array_filter([
                    'item_types' => 'design',
                    'sort_by' => 'modified_descending',
                    'limit' => 100,
                    'continuation' => $continuation,
                ]));

                foreach ($page['items'] ?? [] as $item) {
                    if (($item['type'] ?? null) === 'design') {
                        yield $item['design'];
                    }
                }

                $continuation = $page['continuation'] ?? null;
            } while ($continuation);
        });
    }

    /**
     * Copy a design, every page of it, into a folder: Canva puts a copy at
     * the top of the projects, and the sync only reads its folder. Canva
     * names the copy itself, the API taking no title. Copying is still a
     * preview of Canva's API.
     *
     * @return array<string, mixed> The copy, as the folder listing gives a design.
     */
    public function copyDesign(string $designId, string $folderId): array
    {
        $copy = $this->call('post', '/designs', ['type' => 'design', 'design_id' => $designId])['design'];
        $this->call('post', '/folders/move', ['to_folder_id' => $folderId, 'item_id' => $copy['id']]);

        return $copy;
    }

    /**
     * Start exporting a design; Canva works on it asynchronously.
     *
     * @param  array<string, mixed>  $format
     * @return string The export job's id.
     */
    public function createExport(string $designId, array $format): string
    {
        return $this->call('post', '/exports', ['design_id' => $designId, 'format' => $format])['job']['id'];
    }

    /**
     * Where an export stands, with one URL per page once it has succeeded.
     *
     * @return array{status: string, urls: list<string>}
     */
    public function export(string $exportId): array
    {
        $job = $this->call('get', "/exports/{$exportId}")['job'];

        return ['status' => $job['status'], 'urls' => $job['urls'] ?? []];
    }

    /**
     * One API call; a 401 refreshes the token and retries once.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws CanvaRateLimited on a 429.
     * @throws CanvaDisconnected when Canva no longer accepts the connection.
     */
    protected function call(string $method, string $path, array $data = []): array
    {
        $response = $this->send($method, $path, $data, $this->accessToken());

        if ($response->status() === 401) {
            $response = $this->send($method, $path, $data, $this->refresh(force: true));
        }

        if ($response->status() === 429) {
            throw new CanvaRateLimited("Canva is rate limiting {$path}.");
        }

        // A move answers 204, without a body.
        return $response->throw()->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function send(string $method, string $path, array $data, string $token): Response
    {
        $request = Http::withToken($token)->acceptJson()->timeout(30);

        return $method === 'get'
            ? $request->get(self::API_URL.$path, $data)
            : $request->asJson()->post(self::API_URL.$path, $data);
    }

    /**
     * Trade the refresh token for new tokens. Canva's refresh tokens work
     * once only, so two jobs must never refresh together: the second one
     * waits for the lock, longer than the token request may take, then
     * reads what the first one stored.
     *
     * @throws CanvaDisconnected when Canva refuses the refresh token.
     */
    protected function refresh(bool $force = false): string
    {
        return Cache::lock('canva-token', 30)->block(25, function () use ($force) {
            $connection = CanvaConnection::current() ?? throw new CanvaDisconnected('Canva is not connected.');

            if (! $force && $connection->expires_at->isAfter(now()->addMinutes(5))) {
                return $connection->access_token;
            }

            try {
                $tokens = $this->requestTokens(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token]);
            } catch (CanvaDisconnected $exception) {
                $connection->delete();

                throw $exception;
            }

            $connection->update([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_at' => now()->addSeconds($tokens['expires_in']),
            ]);

            return $tokens['access_token'];
        });
    }

    /**
     * @param  array<string, string>  $form
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     *
     * @throws CanvaDisconnected when Canva refuses the grant (400 or 401): the connection is over.
     * @throws CanvaRateLimited on a 429.
     * @throws RequestException on any other failure, such as an outage: worth retrying, not disconnecting.
     */
    protected function requestTokens(array $form): array
    {
        $response = $this->tokenClient()->post(self::API_URL.'/oauth/token', $form);

        if ($response->status() === 429) {
            throw new CanvaRateLimited('Canva is rate limiting the token endpoint.');
        }

        if (in_array($response->status(), [400, 401], true)) {
            throw new CanvaDisconnected("Canva refused the token request (HTTP {$response->status()}).");
        }

        return $response->throw()->json();
    }

    protected function tokenClient(): PendingRequest
    {
        return Http::asForm()
            ->withBasicAuth((string) config('services.canva.client_id'), (string) config('services.canva.client_secret'))
            ->timeout(20);
    }
}
