<?php

namespace App\Mcp\Tools\Concerns;

use App\Mcp\Servers\GalleryServer;
use Laravel\Mcp\Request;

trait RequiresWriteScope
{
    /**
     * A tool that is not registered is neither listed nor callable.
     */
    public function shouldRegister(Request $request): bool
    {
        return (bool) $request->user()?->tokenCan(GalleryServer::WRITE_SCOPE);
    }
}
