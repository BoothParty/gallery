<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Canva answered 429: the job should come back later rather than fail.
 */
class CanvaRateLimited extends RuntimeException
{
    //
}
