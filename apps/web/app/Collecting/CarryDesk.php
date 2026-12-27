<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabBag;
use App\Lab\LabPlace;
use App\Refusal;
use App\Scripts\ScriptCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A bag from hand to hand: two names, a time, and how warm it is. Too warm is a warning for a person. The program never refuses a tube by itself. */
final readonly class CarryDesk
{
    public function __construct(private CollectRules $rules, private ScriptCode $codes, private PickupDesk $visits) {}

    /** The bag was packed a moment ago. Gives it a second code, for the outside. */
    public function packed(LabBag $bag, ?float $degrees, ?string $noTemp, Centre $centre, StaffMember $me): void
    {
        if (! $this->visits->on($centre) || $bag->carry !== null) {
            return;
        }

        DB::transaction(function () use ($bag, $degrees, $noTemp, $me): void {
            $bag->update(['carry' => $this->codes->fresh()]);
            DB::table('lab_carry_links')->insert(['fingerprint' => self::fingerprint((string) $bag->carry), 'for_centre_id' => $bag->getAttribute('centre_id'), 'bag_id' => $bag->id, 'ends_at' => now()->addDays($this->rules->number('carryDays'))]);
            $this->write($bag, 'out', $me->name, $bag->carrier, $degrees, $noTemp, $bag->id, $me);
        });
    }

    /**
     * @param  'carry'|'lab'  $step
     * @param  string  $giver  Empty: whoever had it last
     */
    public function hand(string $bagId, string $step, string $giver, string $taker, ?float $degrees, ?string $noTemp, string $key, ?StaffMember $me): void
    {
        DB::transaction(function () use ($bagId, $step, $giver, $taker, $degrees, $noTemp, $key, $me): void {
            $bag = LabBag::query()->with('lab')->lockForUpdate()->findOrFail($bagId);

            if (BagHand::query()->where('key', $key)->exists()) {
                return;
            }

            $last = BagHand::query()->where('bag_id', $bag->id)->latest('id')->first();
            $last?->step === 'lab' && throw new Refusal('The laboratory has this bag already.');
            $this->write($bag, $step, $giver !== '' ? $giver : ($last->taker ?? $bag->carrier), $taker, $degrees, $noTemp, $key, $me);
        });
    }

    /** A person talked with the laboratory. What happens to each tube is said at the tube. */
    public function decide(string $bagId, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($bagId, $words, $me): void {
            $bag = LabBag::query()->lockForUpdate()->findOrFail($bagId);
            $bag->watch === 'open' || throw new Refusal('Somebody has decided already.');
            $bag->update(['watch' => 'seen', 'watch_words' => $words, 'watch_by' => $me->id, 'watch_at' => now()]);
        });
    }

    public function limit(string $labId, string $keep, float $low, float $high, Country $country, StaffMember $me): void
    {
        $low < $high || throw ValidationException::withMessages(['high' => 'The second number has to be higher.']);
        LabPlace::query()->findOrFail($labId);
        KeepLimit::query()->updateOrCreate(['lab_id' => $labId, 'keep' => $keep], ['low' => $low, 'high' => $high, 'copied_by' => $me->id, 'copied_on' => $country->today()->toDateString()]);
    }

    /** @return ?array{centre: string, bag: string} */
    public static function find(string $typed): ?array
    {
        $found = DB::table('lab_carry_links')->where('fingerprint', self::fingerprint($typed))->where('ends_at', '>', now())->first();

        return $found === null ? null : ['centre' => (string) $found->for_centre_id, 'bag' => (string) $found->bag_id];
    }

    private static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', 'carry:'.ScriptCode::plain($code), config()->string('app.key'));
    }

    private function write(LabBag $bag, string $step, string $giver, string $taker, ?float $degrees, ?string $noTemp, string $key, ?StaffMember $me): void
    {
        $limit = KeepLimit::query()->where(['lab_id' => $bag->lab_id, 'keep' => $bag->keep])->first();
        $warmth = CollectRules::judge($degrees, $limit?->low, $limit?->high);
        BagHand::create(['bag_id' => $bag->id, 'key' => $key, 'step' => $step, 'giver' => $giver, 'taker' => $taker, 'degrees' => $degrees, 'no_temp' => $degrees === null ? $noTemp : null, 'low' => $limit?->low, 'high' => $limit?->high, 'warmth' => $warmth, 'by_id' => $me?->id]);
        // Too warm once more after somebody has decided: that is new.
        in_array($warmth, ['warm', 'cold'], true) && $bag->update(['watch' => 'open', 'watch_words' => null, 'watch_by' => null, 'watch_at' => null]);
    }
}
