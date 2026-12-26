<?php

declare(strict_types=1);

return [
    /*
     | Clickable test screens. They hold made-up people only and have no sign-in.
     | Off by default; never turn them on in production.
     */
    'demo' => (bool) env('PLATFORM_DEMO', false),

    /*
     | A door without a code, for the people who check our apps for the stores. It works only together with 'demo'
     | and never in production. See docs/stores/README.md
     */
    'look_around' => (bool) env('PLATFORM_LOOK_AROUND', false),

    /*
     | The cell this installation serves. A cell holds about 1,000 centres.
     | See docs/decisions/0003-separate-centres.md
     */
    'cell' => env('PLATFORM_CELL', 'za-1'),

    /*
     | The version of the program that runs here. The release sets it.
     */
    'version' => env('PLATFORM_VERSION', 'development'),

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

    /*
     | Backups. The public key locks them, the private key opens them and is never on this server.
     | See docs/safety/backup.md
     */
    'backup' => [
        'disk' => env('BACKUP_DISK', 'local'),
        'public_key' => env('BACKUP_PUBLIC_KEY', ''),
        'private_key_file' => env('BACKUP_PRIVATE_KEY_FILE', ''),
        'programs' => env('BACKUP_PG_BIN', ''),
    ],
];
