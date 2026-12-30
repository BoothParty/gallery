<?php

namespace App\Http\Controllers\OAuth;

use App\Mcp\Servers\GalleryServer;
use App\Services\ConnectedApps;
use Exception;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Contracts\AuthorizationViewResponse;
use Laravel\Passport\Exceptions\OAuthServerException;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\RetrievesAuthRequestFromSession;
use League\OAuth2\Server\Exception\OAuthServerException as LeagueException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages an AI client sends a team member through to be let in. Passport
 * does the protocol; this adds the choice of what is granted, and a page to
 * read where Passport would answer with a bare redirect or JSON.
 */
class ConsentController extends AuthorizationController
{
    use RetrievesAuthRequestFromSession;

    public function authorize(
        ServerRequestInterface $psrRequest,
        Request $request,
        ResponseInterface $psrResponse,
        AuthorizationViewResponse $viewResponse,
    ): Response|AuthorizationViewResponse {
        try {
            return parent::authorize($psrRequest, $request, $psrResponse, $viewResponse);
        } catch (OAuthServerException $e) {
            if ($e->getResponse()->isRedirection()) {
                throw $e;
            }

            $previous = $e->getPrevious();

            return $this->invalidRequest(
                $previous instanceof LeagueException ? $previous->getErrorType() : 'invalid_request',
                $e->getResponse()->getStatusCode(),
            );
        }
    }

    /**
     * The new consent replaces the previous one: the tokens it had granted
     * would otherwise keep the rights the user has just taken back.
     */
    public function approve(
        Request $request,
        ResponseInterface $psrResponse,
        ClientRepository $clients,
        ConnectedApps $connectedApps,
    ): Response {
        $authRequest = $this->pendingRequest($request);

        if ($authRequest === null) {
            return $this->invalidRequest('expired_request', 400);
        }

        $canWrite = $request->boolean('write');

        $authRequest->setScopes([
            new Scope(Registrar::OAUTH_SCOPE),
            ...($canWrite ? [new Scope(GalleryServer::WRITE_SCOPE)] : []),
        ]);

        $callbackUrl = (string) $this->approveRequest($authRequest, $psrResponse)->headers->get('Location');

        $clientId = $authRequest->getClient()->getIdentifier();
        $connectedApps->revoke($request->user(), $clientId);

        return $this->page('oauth.authorized', [
            'client' => $clients->find($clientId),
            'callbackUrl' => $callbackUrl,
            'canWrite' => $canWrite,
        ]);
    }

    /**
     * The page links back to the client, which is how it learns of the
     * refusal instead of waiting for an answer.
     */
    public function deny(Request $request, ResponseInterface $psrResponse, ClientRepository $clients): Response
    {
        $authRequest = $this->pendingRequest($request);

        if ($authRequest === null) {
            return $this->invalidRequest('expired_request', 400);
        }

        $authRequest->setAuthorizationApproved(false);

        try {
            $response = $this->withErrorHandling(fn (): Response => $this->convertResponse(
                $this->server->completeAuthorizationRequest($authRequest, $psrResponse),
            ));
        } catch (OAuthServerException $e) {
            $response = $e->getResponse();
        }

        return $this->page('oauth.denied', [
            'client' => $clients->find($authRequest->getClient()->getIdentifier()),
            'callbackUrl' => (string) $response->headers->get('Location'),
        ]);
    }

    /**
     * Always ask: a silent approval would hand out the scopes the client asked
     * for rather than the ones the user picked.
     */
    protected function canReuseConsent(ServerRequestInterface $psrRequest, AuthorizationRequestInterface $authRequest): bool
    {
        return false;
    }

    /**
     * The request the user is answering, or null once answered, replaced by
     * another tab's or gone with the session.
     */
    private function pendingRequest(Request $request): ?AuthorizationRequestInterface
    {
        try {
            return $this->getAuthRequestFromSession($request);
        } catch (Exception) {
            return null;
        }
    }

    private function invalidRequest(string $error, int $status): Response
    {
        return $this->page('oauth.invalid', ['error' => $error], $status);
    }

    /**
     * These pages may hold an authorization code, so no copy is kept.
     *
     * @param  array<string, mixed>  $data
     */
    private function page(string $view, array $data, int $status = 200): Response
    {
        return response()->view($view, $data, $status)->header('Cache-Control', 'no-store');
    }
}
