<?php

declare(strict_types=1);

namespace App\Failures;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\HqMember;
use App\Look\Looks;
use App\Refusal;
use App\Watch\Alarm;
use App\Watch\AlarmDesk;
use Illuminate\Support\Facades\DB;

/** From a ward at night to the person on call at HQ. It uses the same way as our own alarms: first, second, then everybody. */
final readonly class NightDesk
{
    public function __construct(private AlarmDesk $alarms, private FailRules $rules, private Looks $looks, private ActivityLog $log) {}

    public function call(Centre $centre, string $phone, string $words, ?string $practice, string $key, StaffMember $me): void
    {
        // HQ needs no patient to help.
        preg_match('/(?<!\d)(?:\d[\s-]?){13}(?!\d)/', $words) === 1 && throw new Refusal('This looks like an ID number. Take it out. The support never needs it, and never names of patients.');
        $alarm = DB::transaction(function () use ($centre, $phone, $words, $practice, $key, $me): ?string {
            DB::statement("select pg_advisory_xact_lock(hashtext('watch'))");

            if (NightCall::query()->where('key', $key)->exists()) {
                return null;
            }

            $kind = $practice === null ? 'hospital' : 'practice';
            Alarm::query()->where(['kind' => $kind, 'about' => $centre->id])->whereNull('ended_at')->exists() && throw new Refusal($practice === null ? 'Somebody of your hospital has called already. Look below who has it.' : 'The support is being called already.');
            // A real call is never refused because of practices.
            NightCall::query()->where('for_centre_id', $centre->id)->when($practice === null, fn ($q) => $q->whereNull('practice_id'), fn ($q) => $q->whereNotNull('practice_id'))->where('created_at', '>', now()->subDay())->count() < $this->rules->number('callsADay') || throw new Refusal($practice === null ? 'Many calls came from here today. Use the phone number on your plan.' : 'You practised this call many times today. That is enough for one day.');
            $alarm = Alarm::create(['kind' => $kind, 'about' => $centre->id, 'level' => 'now', 'words' => mb_substr($this->looks->of($centre)->name(), 0, 200), 'created_at' => now()]);
            NightCall::create(['for_centre_id' => $centre->id, 'alarm_id' => $alarm->id, 'practice_id' => $practice, 'name' => $me->name, 'phone' => $phone, 'words' => $words, 'key' => $key]);
            $this->log->centre($me, $practice === null ? 'failure.called' : 'failure.called_practice');

            return $alarm->id;
        });
        $alarm === null || $this->alarms->callNow($alarm);
    }

    public function back(string $id, Centre $centre): void
    {
        DB::transaction(function () use ($id, $centre): void {
            $call = $this->open($id, $centre);
            $call->alarm->taken_at === null && throw new Refusal('Nobody of the support has taken it yet. Who did you speak with? Ask for the name.');
            $call->back_at === null && $call->update(['back_at' => now()]);
        });
    }

    /** The hospital says that it is over. Whoever was woken hears it. */
    public function over(string $id, string $words, Centre $centre, StaffMember $me): void
    {
        $call = $this->open($id, $centre);
        $this->alarms->over($call->alarm_id, $words, "{$me->name}, {$this->looks->of($centre)->name()}");
        $this->log->centre($me, 'failure.call_over');
    }

    public function overByHq(string $alarm, string $words, HqMember $by): void
    {
        $call = NightCall::query()->where('alarm_id', $alarm)->firstOrFail();
        $call->alarm->taken_at === null && throw new Refusal('Take it first, and call the hospital.');
        $this->alarms->over($alarm, $words, $by->name);
        $this->log->hq($by, 'alarm.call_over');
    }

    private function open(string $id, Centre $centre): NightCall
    {
        $call = NightCall::query()->with('alarm')->where('for_centre_id', $centre->id)->findOrFail($id);
        $call->alarm->ended_at === null || throw new Refusal('It is over already.');

        return $call;
    }
}
