<?php

namespace App\Services;

use App\Exceptions\CanvaDisconnected;
use App\Models\CanvaConnection;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Every call to Canva's Connect API goes through here: the OAuth handshake,
 * then the calls the frames sync needs.
 */
class Canva
{
    public const string AUTHORIZE_URL = 'https://www.canva.com/api/oauth/authorize';

    public const string API_URL = 'https://api.canva.com/rest/v1';

    public const string SCOPES = 'folder:read design:meta:read design:content:read';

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
     * @param  array<string, string>  $form
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     *
     * @throws CanvaDisconnected when Canva refuses the grant.
     */
    protected function requestTokens(array $form): array
    {
        $response = $this->tokenClient()->post(self::API_URL.'/oauth/token', $form);

        if ($response->failed()) {
            throw new CanvaDisconnected("Canva refused the token request (HTTP {$response->status()}).");
        }

        return $response->json();
    }

    protected function tokenClient(): PendingRequest
    {
        return Http::asForm()
            ->withBasicAuth((string) config('services.canva.client_id'), (string) config('services.canva.client_secret'))
            ->timeout(20);
    }
}
