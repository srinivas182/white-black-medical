<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\StayFinal\FinalDesk;
use App\StayFinal\StayFinal;
use App\Wards\Stay;
use App\Wards\WardBook;
use Illuminate\Validation\ValidationException;

/** The first days with real money of a hospital. The program compares, people decide. No amount is ever changed here. */
final readonly class MoneyDayDesk
{
    public function __construct(private FinalDesk $finals, private MoneyGate $gate, private DaySums $sums, private WardBook $book, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->finals->on($centre) && $this->gate->on($centre);
    }

    /** @param  list<array{key: ?string, words: string}>  $lines */
    public function plan(array $lines, int $looks, StaffMember $me): void
    {
        $this->book->alone(function () use ($lines, $looks, $me): void {
            MoneyBegin::query()->exists() && throw new Refusal('Your hospital has begun already. The list stays as it was.');
            $old = MoneyPlan::query()->orderByDesc('id')->first();
            $words = array_column($old->lines ?? [], 'words', 'key');
            $used = [];
            $new = array_map(function (array $l) use ($words, &$used): array {
                // Other words are another thing: nobody has ticked these.
                $key = $l['key'] !== null && ($words[$l['key']] ?? null) === $l['words'] && ! isset($used[$l['key']]) ? $l['key'] : str()->lower(str()->random(8));
                $used[$key] = true;

                return ['key' => $key, 'words' => $l['words']];
            }, $lines);

            if ($old === null || $old->lines !== $new || $old->looks !== $looks) {
                MoneyPlan::create(['lines' => $new, 'looks' => $looks, 'made_by' => $me->id]);
                $this->log->centre($me, 'moneyday.list', ['count' => (string) count($new)]);
            }
        });
    }

    public function tick(string $ready, bool $done, StaffMember $me): void
    {
        $this->book->alone(function () use ($ready, $done, $me): void {
            MoneyBegin::query()->exists() && throw new Refusal('Your hospital has begun already.');
            in_array($ready, array_column(MoneyPlan::query()->orderByDesc('id')->first()->lines ?? [], 'key'), true) || abort(404);
            (MoneyTick::query()->where('ready', $ready)->orderByDesc('id')->first()->done ?? false) === $done || MoneyTick::create(['ready' => $ready, 'done' => $done, 'made_by' => $me->id]);
        });
    }

    public function sign(string $print, string $words, StaffMember $me): void
    {
        $this->book->alone(function () use ($print, $words, $me): void {
            self::ready() || throw new Refusal('Something on the list is not ready yet.');
            hash_equals(MoneyGate::print(), $print) || throw new Refusal('Something has changed since you opened the page. Look at it again.');
            MoneySign::query()->where(['print' => $print, 'made_by' => $me->id])->exists() && throw new Refusal('You have signed this already. A second person has to look too.');
            MoneySign::create(['print' => $print, 'words' => $words, 'name' => $me->name, 'made_by' => $me->id]);
            $this->log->centre($me, 'moneyday.signed', []);
        });
    }

    /** From now on real bills of stays can be closed. A person says it. */
    public function begin(StaffMember $me): void
    {
        $this->book->alone(function () use ($me): void {
            if (MoneyBegin::query()->exists()) {
                return;
            }

            $print = MoneyGate::print();
            self::ready() && MoneySign::query()->where('print', $print)->count() >= 2 || throw new Refusal('It is too early. The list has to be ready, and two people have to sign.');
            MoneyBegin::create(['print' => $print, 'made_by' => $me->id]);
            $this->log->centre($me, 'moneyday.begun', []);
        });
    }

    public static function ready(): bool
    {
        $lines = MoneyPlan::query()->orderByDesc('id')->first()->lines ?? [];
        $ticks = MoneyTick::query()->orderBy('id')->pluck('done', 'ready');

        return $lines !== [] && array_filter($lines, fn (array $l): bool => ! ($ticks[$l['key']] ?? false)) === [];
    }

    public function wait(string $stay, string $why, ?string $who, ?string $until, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($stay, $why, $who, $until, $centre, $me): void {
            $of = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'gone')->where('way', '<>', 'mistake')->findOrFail($stay);
            FinalDesk::live(StayFinal::query()->where('stay_id', $of->id)->whereNull('off_at')->first()) && throw new Refusal('This stay has its bill already.');
            $errors = array_filter([
                'who' => $who === null || StaffMember::query()->where('status', 'active')->whereKey($who)->exists() ? null : 'Choose somebody who works here.',
                'until' => $until !== null && $until < Country::of($centre->country)->today()->toDateString() ? 'Choose today or a day to come.' : null,
            ]);
            $errors === [] || throw ValidationException::withMessages($errors);
            BillWait::create(['stay_id' => $of->id, 'why' => $why, 'who' => $who, 'until_on' => $until, 'made_by' => $me->id]);
            $this->log->centre($me, 'moneyday.waits', ['person' => $of->patient->name()], patientId: $of->patient_id);
        });
    }

    /** A second person, for exactly this draft. Written again, it is another draft. */
    public function look(string $final, bool $fine, ?string $words, StaffMember $me): string
    {
        return $this->book->alone(function () use ($final, $fine, $words, $me): string {
            $of = StayFinal::query()->findOrFail($final);
            $of->off_at === null && $of->bill_id === null && $of->none_why === null || throw new Refusal('This draft is not the newest one any more. Load the page again.');
            $of->made_by !== $me->id || throw new Refusal('You wrote this draft. Somebody else has to look at it.');
            BillLook::create(['final_id' => $of->id, 'fine' => $fine, 'words' => $words, 'made_by' => $me->id]);
            $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($of->stay_id);
            $this->log->centre($me, 'moneyday.looked', ['person' => $stay->patient->name()], patientId: $stay->patient_id);

            return $stay->id;
        });
    }

    /** Typed before our number is shown. A second reading stands beside the first one. */
    public function read(string $day, string $way, int $cents, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($day, $way, $cents, $centre, $me): void {
            $this->past($day, $centre);
            MoneyRead::create(['day' => $day, 'way' => $way, 'cents' => $cents, 'made_by' => $me->id]);
        });
    }

    /**
     * Everything the same: one person closes the day. Something different: one person says why, and another one agrees.
     *
     * @return bool The day is closed now
     */
    public function close(string $day, string $print, ?string $why, Centre $centre, StaffMember $me): bool
    {
        return $this->book->alone(function () use ($day, $print, $why, $centre, $me): bool {
            $this->past($day, $centre);
            $now = $this->sums->of($day, Country::of($centre->country));
            hash_equals($now['print'], $print) || throw new Refusal('Something has changed since you opened the page. Look at it again.');
            $lines = MoneyClose::query()->where(['day' => $day, 'print' => $print])->orderBy('id')->get();
            $lines->contains('agrees', true) && throw new Refusal('This day is closed already.');
            $now['waits'] === [] || throw new Refusal('First count every drawer, and read the card machine and the bank.');
            $said = $lines->where('agrees', false)->last();
            $agrees = $now['off'] === 0 || $said !== null;
            $said !== null && $said->made_by === $me->id && $now['off'] !== 0 && throw new Refusal('You wrote why. Somebody else has to agree.');
            $agrees || $why !== null || throw ValidationException::withMessages(['why' => 'Write why it is different.']);
            MoneyClose::create(['day' => $day, 'print' => $print, 'off_cents' => $now['off'], 'why' => $agrees ? null : $why, 'agrees' => $agrees, 'made_by' => $me->id]);
            $this->log->centre($me, $agrees ? 'moneyday.closed' : 'moneyday.why', ['day' => $day]);

            return $agrees;
        });
    }

    private function past(string $day, Centre $centre): void
    {
        $day <= Country::of($centre->country)->today()->toDateString() || throw new Refusal('This day has not come yet.');
    }
}
