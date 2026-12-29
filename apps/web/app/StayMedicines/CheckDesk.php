<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Wards\Stay;
use Illuminate\Support\Collection;

/** The hospital pharmacist looks at each medicine. Only a person says "fine", and only a person proposes a dose. */
final readonly class CheckDesk
{
    public function __construct(private OrderDesk $orders, private ActivityLog $log) {}

    /** @param  array{kind: string, words: ?string, source: ?string, key: string}  $said */
    public function say(string $stay, string $id, array $said, Centre $centre, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($id, $said, $centre, $me): void {
            if (MedicineTalk::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $m = OrderDesk::open($s->id, $id, Country::of($centre->country)->today());
            $m->made_by !== $me->id || throw new Refusal('You signed this medicine. Another person has to look at it.');
            $talks = MedicineTalk::query()->where('medicine_id', $m->id)->orderBy('created_at')->orderBy('id')->get()->toBase();
            $state = self::state($talks);
            $said['kind'] === 'fine' && $state === 'fine' && throw new Refusal('A colleague has looked at this already.');
            $said['kind'] !== 'fine' && in_array($state, ['ask', 'dose', 'stop'], true) && throw new Refusal('A question waits for the doctor already. Take it back first.');
            // "Fine" closes the own open question: it needs no answer any more.
            $said['kind'] === 'fine' && $talks->filter(fn (MedicineTalk $t): bool => $t->kind !== 'fine' && $t->end_at === null)->each(fn (MedicineTalk $t) => $t->update(['end_as' => 'back', 'end_by' => $me->id, 'end_at' => now()]));
            MedicineTalk::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'made_by' => $me->id, 'key' => $said['key'], 'medicine_id' => $m->id, 'kind' => $said['kind'], 'words' => $said['words'], 'source' => $said['source']]);
            $this->write($me, $said['kind'] === 'fine' ? 'medicine.looked' : 'medicine.asked', $s);
        });
    }

    /** The doctor answers. "Yes" to a dose or to stopping is not here: that is a new signature, or the stop itself. */
    public function answer(string $stay, string $id, bool $no, string $words, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($id, $no, $words, $me): void {
            $talk = MedicineTalk::query()->where('stay_id', $s->id)->where('kind', '<>', 'fine')->findOrFail($id);
            $talk->end_at === null || throw new Refusal('This has an answer already.');
            $talk->kind === 'ask' || $no || throw new Refusal('Change or stop the medicine, or say no with a reason.');
            $talk->update(['end_as' => $no ? 'no' : 'said', 'end_words' => $words, 'end_by' => $me->id, 'end_at' => now()]);
            $this->write($me, 'medicine.answered', $s);
        });
    }

    /** The pharmacist takes the question back. */
    public function back(string $stay, string $id, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($id, $me): void {
            $talk = MedicineTalk::query()->where('stay_id', $s->id)->where('kind', '<>', 'fine')->findOrFail($id);
            $talk->end_at === null || throw new Refusal('This has an answer already.');
            $talk->update(['end_as' => 'back', 'end_by' => $me->id, 'end_at' => now()]);
        });
    }

    /**
     * @param  Collection<int, MedicineTalk>  $talks  Of one medicine, the oldest first
     * @return 'new'|'fine'|'ask'|'dose'|'stop'|'again'
     */
    public static function state(Collection $talks): string
    {
        $last = $talks->last();

        return match (true) {
            $last === null => 'new', $last->kind === 'fine' => 'fine',
            // Answered, or taken back: somebody has to look once more.
            $last->end_at !== null => 'again', $last->kind === 'dose' => 'dose', $last->kind === 'stop' => 'stop', default => 'ask',
        };
    }

    private function write(StaffMember $me, string $what, Stay $s): void
    {
        $this->log->centre($me, $what, ['person' => Patient::query()->withoutGlobalScope('real')->findOrFail($s->patient_id)->name()], patientId: $s->patient_id);
    }
}
