<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Refusal;
use App\Safety\WorkPaper;
use App\Scripts\Giving;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Gives out medicine of a signed prescription from the own shelf. One person prepares it, somebody looks again
 * and hands it out. Only who has an own licence for it may hand it out.
 */
final readonly class Dispensary
{
    /** Either of these papers under Safety, with a day that has not passed. */
    private const array LICENCES = ['dispensing', 'sapc'];

    public function __construct(private ShelfBook $book, private Giving $giving, private Looks $looks) {}

    public function prepare(string $scriptId, int $line, ShelfItem $item, int $amount, bool $otherName, bool $paperSeen, string $key, Centre $centre, StaffMember $by, string $early = ''): ShelfGive
    {
        $this->book->oneByOne();
        $before = ShelfGive::query()->where('key', $key)->first();

        if ($before !== null) {
            return $before;
        }

        ['script' => $script, 'item' => $wanted, 'most' => $most, 'due' => $due] = $this->giving->look($scriptId, $line, $centre);
        $script->signed === 'paper' && ! $paperSeen && throw ValidationException::withMessages(['paper' => 'It counts only with a signature by hand. Look at the paper, and tick this.']);
        ShelfGive::query()->where(['prescription_id' => $script->id, 'line' => $line, 'state' => 'ready'])->exists() && throw new Refusal('This is prepared already. Look at it, or stop it first.');
        $amount > $most && throw ValidationException::withMessages(['amount' => "At most {$most} {$wanted['unit']} at one time."]);

        $due !== null && Country::of($centre->country)->today()->toDateString() < $due && mb_strlen($early) < 3 && throw ValidationException::withMessages(['early' => 'The doctor wrote that the next one is due on '.Carbon::parse($due)->format('j F Y').'. Write why you give it earlier.']);
        match (true) {
            self::plain($item->strength) !== self::plain($wanted['strength']) => throw new Refusal("The doctor wrote {$wanted['strength']}, and this is {$item->strength}. Take the right strength, or ask the doctor."),
            $item->unit !== $wanted['unit'] => throw new Refusal("The doctor wrote {$wanted['unit']}, and this is counted in {$item->unit}. Ask the doctor."),
            ($item->schedule ?? '') !== $wanted['schedule'] => throw new Refusal("The doctor wrote schedule {$wanted['schedule']}. On your shelf it stands with another one. Find out which is right."),
            self::plain($item->name) !== self::plain($wanted['name']) && ! $otherName => throw ValidationException::withMessages(['same' => "The doctor wrote {$wanted['name']}. Tick this only if {$item->name} has the same active ingredient."]),
            default => null,
        };

        return ShelfGive::create(['prescription_id' => $script->id, 'line' => $line, 'item_id' => $item->id, 'amount' => $amount, 'picks' => $this->book->plan($item, $amount, Country::of($centre->country)), 'prepared_by' => $by->id, 'key' => $key, 'early' => $early === '' ? null : $early]);
    }

    public function handOut(ShelfGive $give, string $alone, Centre $centre, StaffMember $by): void
    {
        $this->book->oneByOne();
        $give = ShelfGive::query()->with(['item', 'script'])->lockForUpdate()->findOrFail($give->id);

        match ($give->state) {
            'done' => throw new Refusal('It was handed out already.'),
            'stopped' => throw new Refusal('Somebody has stopped it. Prepare it again.'),
            default => null,
        };

        $licence = self::licence($by, $centre) ?? throw new Refusal('Only who has an own licence hands out medicine. Write your licence to dispense, or your number at the Pharmacy Council, under Safety.');
        $mustBeTwo = $give->item->book && $give->prepared_by === $by->id;

        if ($mustBeTwo) {
            self::others($by) > 0 && throw new Refusal('This medicine is controlled. Somebody else has to look at it and hand it out.');
            mb_strlen($alone) < 5 && throw ValidationException::withMessages(['alone' => 'Nobody else can look. Write why, it stands in the book.']);
        }

        foreach ($give->picks as $pick) {
            $stock = ShelfStock::query()->findOrFail($pick['stock']);
            $gone = Pulls::isPulled($give->item, $stock->batch) || ($stock->ends_on !== null && $stock->ends_on < Country::of($centre->country)->today()->toDateString());
            $gone && throw new Refusal("Batch {$stock->batch} may not be given any more. Stop it, and prepare it again.");
        }

        $batches = $this->book->given($give, $give->script->patient_id, $by);
        $this->giving->give($give->prescription_id, $give->line, $give->amount, ['pharmacy' => $this->looks->of($centre)->name(), 'pharmacist' => $by->name, 'registration' => $licence, 'note' => 'Batch '.implode(', ', $batches).($give->early === null ? '' : '. Earlier: '.$give->early)], $give->id, $centre, $by);
        $give->update(['state' => 'done', 'checked_by' => $by->id, 'checked_at' => now(), 'alone' => $mustBeTwo ? $alone : null]);
    }

    public function stop(ShelfGive $give): void
    {
        $this->book->oneByOne();
        ShelfGive::query()->whereKey($give->id)->where('state', 'ready')->update(['state' => 'stopped']) === 0 && throw new Refusal('It is not waiting any more.');
    }

    /** The number of the licence that lets this person hand out medicine. */
    public static function licence(StaffMember $me, Centre $centre): ?string
    {
        return WorkPaper::query()->where(['staff_member_id' => $me->id, 'gone' => false])->whereIn('kind', self::LICENCES)->where('ends_on', '>=', Country::of($centre->country)->today()->toDateString())->orderBy('kind')->first()?->number;
    }

    /** How many others here may give out medicine. */
    public static function others(StaffMember $me): int
    {
        return StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::Dispense))->count();
    }

    /** "10 mg" and "10MG" are the same. */
    public static function plain(string $words): string
    {
        return mb_strtolower((string) preg_replace('/[\s]+/u', '', str_replace(',', '.', $words)));
    }
}
