<?php

namespace App\Exceptions;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Documenso refused a call or did not answer. It reaches JSON callers as a
 * readable 502 rather than a 500, and is still reported.
 */
class DocumensoException extends RuntimeException
{
    /**
     * @param  int|null  $status  Documenso's HTTP status; null when it did not answer.
     */
    public function __construct(string $message, public readonly ?int $status, RequestException|ConnectionException $previous)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function from(RequestException|ConnectionException $exception): self
    {
        return $exception instanceof RequestException
            ? new self("Documenso turned the request down (HTTP {$exception->response->status()}).", $exception->response->status(), $exception)
            : new self('Documenso is not answering. Try again in a moment.', null, $exception);
    }

    public function render(Request $request): JsonResponse|false
    {
        return $request->expectsJson() ? response()->json(['message' => $this->getMessage()], 502) : false;
    }
}
