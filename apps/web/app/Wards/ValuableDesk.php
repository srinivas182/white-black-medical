<?php

declare(strict_types=1);

namespace App\Wards;

use App\Centres\StaffMember;
use App\Refusal;
use Illuminate\Database\Eloquent\Builder;

/** Things that the hospital keeps for somebody. Always two people, and no word about what a thing is worth. */
final readonly class ValuableDesk
{
    public function __construct(private WardRules $rules, private WardBook $book, private AdmissionDesk $desk) {}

    /**
     * @param  list<string>  $things
     * @param  ?string  $witness  The second person of the hospital. Null: the patient was the second one
     */
    public function take(string $id, array $things, string $kept, ?string $witness, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $things, $kept, $witness, $me): void {
            $of = Admission::query()->findOrFail($id);
            $stay = $of->stay_id === null ? null : Stay::query()->findOrFail($of->stay_id);
            $stay !== null && in_array($stay->state, ['asked', 'in'], true) || throw new Refusal($stay === null ? 'This person is not here yet.' : 'This stay is over.');
            StayValuable::query()->where('stay_id', $stay->id)->whereNotIn('id', $this->back())->count() + count($things) <= $this->rules->mostValuables || throw new Refusal("At most {$this->rules->mostValuables} things for one person. Can somebody take the rest home?");
            $name = $witness === null ? $this->desk->patient($of)->name() : $this->second($witness, $me);

            foreach ($things as $what) {
                StayValuable::create(['stay_id' => $stay->id, 'what' => $what, 'kept' => $kept, 'taken_by' => $me->id, 'witness_id' => $witness, 'witness' => $name]);
            }

            $this->desk->say('admission.kept', $of, $me, ['count' => (string) count($things)]);
        });
    }

    /** @param  list<string>  $ids */
    public function giveBack(string $id, array $ids, string $to, ?string $witness, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $ids, $to, $witness, $me): void {
            $of = Admission::query()->findOrFail($id);
            $things = StayValuable::query()->where('stay_id', $of->stay_id)->whereKey($ids)->whereNotIn('id', $this->back())->orderBy('id')->get();
            $things->count() === count(array_unique($ids)) || throw new Refusal('One of these things went back already. Look at the list again.');
            // To the patient, the patient is the second one. To somebody else two people of the hospital look.
            $name = $witness === null ? null : $this->second($witness, $me);
            $things->each(fn (StayValuable $v) => ValuableMove::create(['valuable_id' => $v->id, 'kind' => 'back', 'words' => $to, 'made_by' => $me->id, 'witness_id' => $witness, 'witness' => $name]));
            $this->desk->say('admission.returned', $of, $me, ['count' => (string) $things->count()]);
        });
    }

    public function move(string $id, string $thing, string $kept, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $thing, $kept, $me): void {
            $of = Admission::query()->findOrFail($id);
            $v = StayValuable::query()->where('stay_id', $of->stay_id)->whereNotIn('id', $this->back())->findOrFail($thing);
            ValuableMove::create(['valuable_id' => $v->id, 'kind' => 'moved', 'words' => $kept, 'made_by' => $me->id, 'witness_id' => null, 'witness' => null]);
            $this->desk->say('admission.moved', $of, $me);
        });
    }

    /** @return Builder<ValuableMove> */
    private function back(): Builder
    {
        return ValuableMove::query()->where('kind', 'back')->select('valuable_id');
    }

    private function second(string $witness, StaffMember $me): string
    {
        $witness !== $me->id || throw new Refusal('The second person has to be somebody else.');

        return StaffMember::query()->where('status', 'active')->find($witness)->name ?? throw new Refusal('This person does not work here now.');
    }
}
