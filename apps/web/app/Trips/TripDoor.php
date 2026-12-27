<?php

declare(strict_types=1);

namespace App\Trips;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The handover for a hospital without an account here. The crew shows a code on the own phone, the other person scans it.
 * The first who opens it says name and work, and only this browser sees the page. After the yes it stays open for a short time, to print.
 */
final readonly class TripDoor
{
    public function __construct(private TripRules $rules, private TripBook $book, private CentreContext $context, private ActivityLog $log) {}

    private static function print(string $code): string
    {
        return hash_hmac('sha256', "trip:{$code}", config()->string('app.key'));
    }

    /** @return string The address. A code from before stops */
    public function make(Trip $trip, StaffMember $me): string
    {
        ($trip->state !== 'on' || $trip->made_by !== $me->id) && throw new Refusal('Only the crew of an open trip can hand it over.');
        $code = bin2hex(random_bytes(20));
        DB::transaction(function () use ($trip, $code): void {
            DB::table('trip_links')->where('trip_id', $trip->id)->delete();
            DB::table('trip_links')->insert(['fingerprint' => self::print($code), 'for_centre_id' => $this->context->requireCentreId(), 'trip_id' => $trip->id, 'ends_at' => now()->addMinutes($this->rules->number('linkMinutes'))]);
        });
        $this->log->centre($me, 'trip.code', ['number' => (string) $trip->number], patientId: $trip->patient_id);

        return route('over.enter', $code);
    }

    /** The code leaves the address at once. */
    public function enter(Request $request, string $code): void
    {
        $print = self::print($code);

        // Scanned a second time on the same device: go on where it was.
        if (($request->session()->get('over')['link'] ?? null) === $print) {
            return;
        }

        $request->session()->forget('over');
        DB::table('trip_links')->where('fingerprint', $print)->whereNull('used_at')->where('ends_at', '>', now())->exists() && $request->session()->put('over', ['link' => $print, 'who' => null]);
    }

    /** @return 'none'|'who'|'open' */
    public function step(Request $request): string
    {
        $over = $this->over($request);

        return $over === null ? 'none' : ($over['who'] === null ? 'who' : 'open');
    }

    public function open(Request $request, string $name, string $job, string $place): void
    {
        $over = $this->over($request);
        // One device only, also when two scan at the same moment.
        ($over === null || DB::table('trip_links')->where('fingerprint', $over['link'])->whereNull('used_at')->where('ends_at', '>', now())->update(['used_at' => now()]) !== 1) && throw new Refusal('This code was used already, or it is too old. Ask the crew for a new one.');
        $request->session()->regenerate();
        $request->session()->put('over', ['link' => $over['link'], 'who' => ['name' => $name, 'job' => $job, 'place' => $place, 'way' => 'link']]);
        $this->inside($request, function (Trip $trip) use ($name): bool {
            $this->log->centre(null, 'trip.opened', ['number' => (string) $trip->number, 'to' => $name], actor: "{$name}, from outside", patientId: $trip->patient_id);

            return true;
        });
    }

    public function take(Request $request, int $read): void
    {
        $over = $this->over($request);
        $who = $over['who'] ?? throw new Refusal('This page is not open any more. Ask the crew for a new code.');
        $done = $this->inside($request, function (Trip $trip) use ($who, $read): bool {
            $this->book->take($trip->id, $who, $read, null);

            return true;
        });
        $done === true || throw new Refusal('This page is not open any more. Ask the crew for a new code.');
        DB::table('trip_links')->where('fingerprint', $over['link'])->update(['ends_at' => now()->addMinutes($this->rules->number('printMinutes'))]);
    }

    /**
     * @template T
     *
     * @param  Closure(Trip, Centre): T  $work
     * @return ?T Null: it is not open
     */
    public function inside(Request $request, Closure $work): mixed
    {
        $over = $this->over($request);
        $link = $over === null || $over['who'] === null ? null : DB::table('trip_links')->where('fingerprint', $over['link'])->whereNotNull('used_at')->where('ends_at', '>', now())->first();
        $centre = $link === null ? null : Centre::query()->where('status', 'active')->find((string) $link->for_centre_id);

        return $link === null || $centre === null ? null : $this->context->run($centre->id, function () use ($link, $centre, $over, $work): mixed {
            $trip = Trip::query()->find((string) $link->trip_id);

            // Closed in another way in the meantime: then this page closes too.
            return $trip === null || ($trip->state !== 'on' && $trip->taken !== $over['who']) ? null : $work($trip, $centre);
        });
    }

    /** @return ?array{link: string, who: ?array{name: string, job: string, place: string, way: string}} */
    private function over(Request $request): ?array
    {
        /** @var ?array{link: string, who: ?array{name: string, job: string, place: string, way: string}} $over */
        $over = $request->session()->get('over');

        return $over;
    }
}
