<?php

namespace App\Services;

use App\Mcp\Servers\GalleryServer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

/**
 * The AI clients a user let in through OAuth.
 */
class ConnectedApps
{
    /**
     * One entry per app still able to act, however many tokens it holds.
     *
     * @return Collection<int, array{id: string, name: string, host: string, can_write: bool, connected_at: string|null, last_used_at: string|null}>
     */
    public function of(User $user): Collection
    {
        return $this->tokensOf($user)
            ->where(fn (Builder $query) => $query
                ->where('expires_at', '>', now())
                ->orWhereHas('refreshToken', fn (Builder $refreshToken) => $refreshToken
                    ->where('revoked', false)
                    ->where('expires_at', '>', now())))
            ->withCasts(['last_used_at' => 'datetime'])
            ->with('client')
            ->latest()
            ->get()
            ->groupBy('client_id')
            ->map(fn (Collection $tokens): array => $this->describe($tokens))
            ->values();
    }

    public function revoke(User $user, string $clientId): void
    {
        $this->tokensOf($user)
            ->where('client_id', $clientId)
            ->with('refreshToken')
            ->get()
            ->each(function (Token $token): void {
                $token->refreshToken?->revoke();
                $token->revoke();
            });
    }

    /**
     * @return Builder<Token>
     */
    private function tokensOf(User $user): Builder
    {
        return Passport::token()->newQuery()->where('user_id', $user->id)->where('revoked', false);
    }

    /**
     * A token is only fetched to be used, so its issue date stands in until
     * its first call.
     *
     * @param  Collection<int, Token>  $tokens  Of one app, latest first.
     * @return array{id: string, name: string, host: string, can_write: bool, connected_at: string|null, last_used_at: string|null}
     */
    private function describe(Collection $tokens): array
    {
        $client = $tokens->first()->client;

        return [
            'id' => $client->id,
            'name' => $client->name,
            'host' => (string) parse_url($client->redirect_uris[0] ?? '', PHP_URL_HOST),
            'can_write' => $tokens->contains(fn (Token $token): bool => $token->can(GalleryServer::WRITE_SCOPE)),
            'connected_at' => $client->created_at?->toIso8601String(),
            'last_used_at' => $tokens->map(fn (Token $token) => $token->last_used_at ?? $token->created_at)->max()?->toIso8601String(),
        ];
    }
}
