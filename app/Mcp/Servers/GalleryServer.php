<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CreatePartyTool;
use App\Mcp\Tools\GetPartyTool;
use App\Mcp\Tools\ListPartiesTool;
use App\Mcp\Tools\ListWeekRentalsTool;
use App\Mcp\Tools\UpdatePartyTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

#[Name('BoothParty Gallery')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
    Manages the photo galleries of BoothParty, a photobooth rental company.

    A party is one event and its gallery. Its `name` identifies it in every tool and is the subdomain the gallery is published under, so it must be unique. Its `display_name` is the title guests read. Once `expire_at` has passed, guests no longer see the pictures.

    The tools that create or update parties are only listed when the user granted that right. If they are missing, tell the user to reconnect this app and allow it.

    Look a party up with `list-parties` before creating it, to avoid duplicates.

    "This week's galleries" are those of the rentals of the coming weekend. To create them, call `list-week-rentals`, then `create-party` once for each rental whose `party_name` is null, with its `id` as `rental_id` and its `suggested_name` as `name`.
    MARKDOWN)]
class GalleryServer extends Server
{
    /**
     * What the user may leave out when connecting an app; reading comes with
     * the `mcp:use` scope every client asks for.
     */
    public const WRITE_SCOPE = 'galleries:write';

    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        ListPartiesTool::class,
        ListWeekRentalsTool::class,
        GetPartyTool::class,
        CreatePartyTool::class,
        UpdatePartyTool::class,
    ];
}
