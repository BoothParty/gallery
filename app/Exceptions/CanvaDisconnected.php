<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * There is no Canva connection, or Canva no longer accepts it: an admin has to
 * connect again from the frames screen.
 */
class CanvaDisconnected extends RuntimeException
{
    //
}
