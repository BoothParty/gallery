<?php

use App\Mcp\Servers\GalleryServer;
use Laravel\Mcp\Facades\Mcp;

/**
 * The app as AI agents drive it, signed in with OAuth only: the personal
 * Sanctum tokens open the API, not this. Kept out of the `api/` prefix, whose
 * routes are exported to openapi.json for the n8n nodes.
 */
Mcp::web('/mcp', GalleryServer::class)
    ->middleware(['auth:api', 'throttle:120,1'])
    ->name('mcp.gallery');
