<?php

declare(strict_types=1);

namespace App\Calls;

use App\Centres\Centre;
use App\Tenancy\CentreContext;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;

/**
 * Brings a call from a phone app into the browser of the phone. The link works once, for two minutes,
 * and opens this one call only: no file, no chat, no other page.
 */
final readonly class CallDoor
{
    private const int SECONDS = 120;

    private const int OPEN_HOURS = 3;

    public function __construct(private Repository $cache, private CentreContext $context) {}

    /** @param  'patient'|'staff'  $side */
    public function link(string $centreId, string $callId, string $side): string
    {
        $code = bin2hex(random_bytes(24));
        $this->cache->put(self::name($code), ['centre' => $centreId, 'call' => $callId, 'side' => $side], self::SECONDS);

        return route('call.enter', $code);
    }

    public function enter(Request $request, string $code): bool
    {
        $name = self::name($code);
        // Two taps at once: only one of them gets in.
        $found = $this->cache->add("{$name}:used", true, self::SECONDS * 2) ? $this->cache->pull($name) : null;

        if (! is_array($found)) {
            return false;
        }

        $request->session()->put('call_door', [...$found, 'until' => now()->addHours(self::OPEN_HOURS)->getTimestamp()]);

        return true;
    }

    /**
     * @template T
     *
     * @param  callable(Call, 'patient'|'staff', Centre): T  $work
     * @return ?T Null: the door is closed
     */
    public function inside(Request $request, callable $work): mixed
    {
        $door = $request->session()->get('call_door');

        if (! is_array($door) || $door['until'] < now()->getTimestamp()) {
            return null;
        }

        $centre = Centre::query()->where('status', 'active')->find((string) $door['centre']);

        return $centre === null ? null : $this->context->run($centre->id, function () use ($door, $centre, $work): mixed {
            $call = Call::query()->with(['visit.person', 'visit.patient'])->lockForUpdate()->find((string) $door['call']);

            return $call === null ? null : $work($call, $door['side'] === 'staff' ? 'staff' : 'patient', $centre);
        });
    }

    private static function name(string $code): string
    {
        return 'call-link:'.hash('sha256', $code);
    }
}
