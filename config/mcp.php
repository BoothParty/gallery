<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | Where a self-registered AI client may receive its authorization code.
    | Anyone can register a client under any name, so this list is what keeps
    | a look-alike consent link from sending a team member's access elsewhere.
    | Add the client's domain here to support another one.
    |
    */

    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
        'https://chatgpt.com',
        'https://vscode.dev',
        'https://insiders.vscode.dev',
        'https://www.cursor.com',
        // Any port, for the clients running on one's own machine.
        'http://localhost',
        'http://127.0.0.1',
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowed Custom Schemes
    |--------------------------------------------------------------------------
    |
    | Schemes desktop clients are called back on instead of HTTPS.
    |
    */

    'custom_schemes' => [
        'cursor',
    ],

];
