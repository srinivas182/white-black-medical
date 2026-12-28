<?php

declare(strict_types=1);

namespace App\LabMachines;

use App\Centres\Centre;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Support\Str;

/**
 * Where the small program of the laboratory rings. It can only put something in. It never gets a name, a test or a result back.
 *
 * @phpstan-type Reply array{status: int, body: array<string, mixed>}
 */
final readonly class MachineDoor
{
    public function __construct(private CentreContext $context, private LinkRules $rules, private MachineReader $reader) {}

    /** @return Reply */
    public function say(string $centreId, string $key, string $said, bool $cut): array
    {
        $raw = base64_decode($said, true);

        if ($raw === false || $raw === '' || strlen($raw) > $this->rules->mostBytes) {
            return ['status' => 422, 'body' => ['got' => false, 'why' => 'This message is empty, broken or too big.']];
        }

        return $this->inside($centreId, $key, function (MachineLink $link) use ($raw, $cut): array {
            // Two at the same moment: the second one waits here and finds the first.
            $link = MachineLink::query()->lockForUpdate()->findOrFail($link->id);
            $print = hash('sha256', $raw);
            $known = MachineMessage::query()->where(['machine_id' => $link->machine_id, 'print' => $print])->exists();

            if (! $known) {
                $message = MachineMessage::create(['machine_id' => $link->machine_id, 'way' => $link->way, 'print' => $print, 'said' => base64_encode($raw), 'size' => strlen($raw), 'cut' => $cut]);
                $this->reader->read($message, $link);
            }

            $link->update(['last_at' => now(), 'beat_at' => now()]);

            return ['status' => 200, 'body' => ['got' => true]];
        });
    }

    /**
     * "I am still here."
     *
     * @return Reply
     */
    public function beat(string $centreId, string $key, int $queue, string $trouble): array
    {
        return $this->inside($centreId, $key, function (MachineLink $link) use ($queue, $trouble): array {
            $link->update(['beat_at' => now(), 'queue' => max(0, min($queue, 1_000_000)), 'trouble' => isset($this->rules->troubles[$trouble]) ? $trouble : null]);

            return ['status' => 200, 'body' => ['got' => true, 'minutes' => $this->rules->beatMinutes]];
        });
    }

    /**
     * @param  Closure(MachineLink): Reply  $work
     * @return Reply
     */
    private function inside(string $centreId, string $key, Closure $work): array
    {
        $no = ['status' => 401, 'body' => ['got' => false, 'why' => 'This key does not fit.']];
        $centre = Str::isUuid($centreId) && $key !== '' ? Centre::query()->find($centreId) : null;

        return $centre === null ? $no : $this->context->run($centre->id, function () use ($centre, $key, $work, $no): array {
            $link = app(LinkDesk::class)->on($centre) ? MachineLink::query()->where(['key_print' => hash('sha256', $key), 'state' => 'on'])->first() : null;

            return $link === null ? $no : $work($link);
        });
    }
}
