<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\SendFailed;
use App\Connections\ViewerService;

/** For test systems. It opens a page of ours that says what would happen, and shows no picture. */
final class TestViewer implements ViewerService
{
    public function address(array $keys, array $order): string
    {
        $this->test($keys);

        return route('centre.imaging.practice', $order['id']);
    }

    public function test(array $keys): void
    {
        $keys['word'] === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
    }
}
