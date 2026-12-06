<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sample Photos
    |--------------------------------------------------------------------------
    |
    | Stand-ins for the guests' photos in the frame previews, laid between the
    | background and the overlay. The photos sit at fixed places, so each one
    | is a transparent image the size of the frame, with the photos in it.
    | Paths are relative to the public folder, by orientation then variant.
    |
    */

    'sample_photos' => [
        'portrait' => [
            'x1' => 'images/frames/sample-portrait-x1.png',
            'x4' => 'images/frames/sample-portrait-x4.png',
        ],
        'landscape' => [
            'x1' => 'images/frames/sample-landscape-x1.png',
            'x4' => 'images/frames/sample-landscape-x4.png',
        ],
    ],

];
