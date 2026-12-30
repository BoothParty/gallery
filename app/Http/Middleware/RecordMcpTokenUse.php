<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dates the last call of a connected app, for its owner to spot the ones no
 * longer in use. An agent calls in bursts, so one write a minute is enough.
 */
class RecordMcpTokenUse
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tokenId = $request->user()?->currentAccessToken()?->oauth_access_token_id;

        if ($tokenId !== null) {
            Passport::token()->newQuery()
                ->whereKey($tokenId)
                ->where(fn (Builder $query) => $query
                    ->whereNull('last_used_at')
                    ->orWhere('last_used_at', '<', now()->subMinute()))
                ->update(['last_used_at' => now()]);
        }

        return $next($request);
    }
}
