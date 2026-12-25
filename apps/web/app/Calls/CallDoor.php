<?php

declare(strict_types=1);

namespace App\Calls;

use App\Centres\Centre;
use App\Tenancy\CentreContext;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    /** An interpreter comes in with an own link, for as long as the visit runs. */
    public function interpreter(Request $request, string $code): void
    {
        $found = DB::table('interpreter_links')->where('fingerprint', Interpreters::fingerprint($code))->where('ends_at', '>', now())->first();
        $request->session()->forget('call_door');

        if ($found === null) {
            return;
        }

        $call = $this->context->run((string) $found->for_centre_id, fn (): ?string => Interpreter::query()->find((string) $found->interpreter_id)?->call_id);
        $call === null || $request->session()->put('call_door', ['centre' => (string) $found->for_centre_id, 'call' => $call, 'side' => 'interpreter', 'interpreter' => (string) $found->interpreter_id, 'until' => now()->addHours(self::OPEN_HOURS)->getTimestamp()]);
    }

    /** Which interpreter sits at this page. */
    public function mine(Request $request): string
    {
        return (string) ($request->session()->get('call_door')['interpreter'] ?? '');
    }

    /**
     * @template T
     *
     * @param  callable(Call, 'patient'|'staff'|'interpreter', Centre): T  $work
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

            // Looked up each time: when the patient or the doctor says stop, the open page is closed too.
            if ($call === null || ($door['side'] === 'interpreter' && ! Interpreter::isWelcome((string) ($door['interpreter'] ?? ''), $call))) {
                return null;
            }

            return $work($call, match ($door['side']) {
                'staff' => 'staff', 'interpreter' => 'interpreter', default => 'patient',
            }, $centre);
        });
    }

    private static function name(string $code): string
    {
        return 'call-link:'.hash('sha256', $code);
    }
}
