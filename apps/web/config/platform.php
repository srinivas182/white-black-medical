<?php

declare(strict_types=1);

return [
    /*
     | Clickable test screens. They hold made-up people only and have no sign-in.
     | Off by default; never turn them on in production.
     */
    'demo' => (bool) env('PLATFORM_DEMO', false),

    /*
     | The cell this installation serves. A cell holds about 1,000 centres.
     | See docs/decisions/0003-separate-centres.md
     */
    'cell' => env('PLATFORM_CELL', 'za-1'),

    /*
     | Where photos of papers lie, locked. Many servers need a shared disk: s3.
     */
    'papers_disk' => env('PLATFORM_PAPERS_DISK', 'local'),

    /*
     | Photos of products in the store. Everybody who has the address may see them.
     */
    'shop_disk' => env('PLATFORM_SHOP_DISK', 'local'),

    'country' => env('PLATFORM_COUNTRY', 'ZA'),

    /*
     | Secret for looking up phone numbers without storing them in the clear.
     | It can never change after the first real account.
     */
    'phone_index_key' => env('PHONE_INDEX_KEY'),
];
