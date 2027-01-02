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
     | One fixed code for all made-up people on a test system that everybody can open, and another one for the accounts of our robot.
     | Six numbers. Then no code stands on the screen. It never works in production. See App\Identity\TestCode
     */
    'test_code' => (string) env('PLATFORM_TEST_CODE', ''),
    // Only the fingerprint stands on the server: printf %s 'the password' | sha256sum
    'test_password' => (string) env('PLATFORM_TEST_PASSWORD_SHA256', ''),
    'robot_code' => (string) env('PLATFORM_ROBOT_CODE', ''),

    /*
     | May search engines and assistants keep our public pages? Only the live system reads this, and nobody but the owner switches it on.
     */
    'open_to_search' => (bool) env('PLATFORM_OPEN_TO_SEARCH', false),

    /*
     | Going live needs the yes of two people of HQ, page Launch. Only the live system asks for it.
     */
    'launch_gate' => (bool) env('PLATFORM_LAUNCH_GATE', env('APP_ENV') === 'production'),

    /*
     | The cell this installation serves. A cell holds about 1,000 centres.
     | See docs/decisions/0003-separate-centres.md
     */
    'cell' => env('PLATFORM_CELL', 'za-1'),

    /*
     | How many centres fit in, and if this cell holds made-up centres only. A new program goes to a test cell first.
     */
    'cell_room' => (int) env('PLATFORM_CELL_ROOM', 1000),
    'cell_test' => (bool) env('PLATFORM_CELL_TEST', false),

    /*
     | Two sites of one cell: one writes, the other one follows. The name of this one, its own address, and the address of the other one.
     | Without the address of another one there is no second site, and nothing changes. See docs/second-site.md
     */
    'site' => env('PLATFORM_SITE', 'a'),
    'own_site' => rtrim((string) env('PLATFORM_OWN_SITE', ''), '/'),
    'other_site' => rtrim((string) env('PLATFORM_OTHER_SITE', ''), '/'),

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

    /*
     | The country that this installation serves, and where its data stands, in words for people: "Cape Town, South Africa".
     | One installation, one country. The rules stand in packages/domain/countries.json
     */
    'country' => env('PLATFORM_COUNTRY', 'ZA'),
    'data_place' => (string) env('PLATFORM_DATA_PLACE', ''),

    /*
     | Addresses under which this server answers, with commas. Any other is refused. Empty on a developer computer only.
     */
    'hosts' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('PLATFORM_HOSTS', env('APP_ENV') === 'production' ? (string) parse_url((string) env('APP_URL'), PHP_URL_HOST) : ''))))),

    /*
     | The load balancer of the hosting, as address ranges with commas. Only then we believe who asked and that it was https.
     */
    'trusted_proxies' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES', ''))))),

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
