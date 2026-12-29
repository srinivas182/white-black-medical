<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Prices\Money;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The hospital writes its own prices for a stay. We put none in.
 * A list counts only after a second person said yes, and from then on nobody can change it: something new is a new list.
 */
final readonly class PriceDesk
{
    public const string UPDATE = 'stay-prices';

    public function __construct(private WardRules $rules, private WardBook $book, private PlanDesk $plans, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->plans->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    public function item(string $name, string $unit, ?string $ward, StaffMember $me): StayItem
    {
        return $this->book->alone(function () use ($name, $unit, $ward, $me): StayItem {
            $this->fresh($name);
            $ward === null || Ward::query()->where('active', true)->whereKey($ward)->exists() || throw new Refusal('This ward is closed. Choose another one.');
            $item = StayItem::create(['name' => $name, 'unit' => $unit, 'ward_id' => $ward, 'made_by' => $me->id]);
            $this->log->centre($me, 'stayprice.item', ['what' => $name]);

            return $item;
        });
    }

    /** Old lists and estimates keep it. */
    public function itemOff(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $item = StayItem::query()->where('active', true)->findOrFail($id);
            $item->update(['active' => false]);
            $this->log->centre($me, 'stayprice.item_off', ['what' => $item->name]);
        });
    }

    /** A new list, empty or with the prices of another one. @param  int  $raise  Hundredths of a percent, for the copy */
    public function start(?string $scheme, ?string $plan, string $from, ?string $copy, int $raise, Country $country, StaffMember $me): StayList
    {
        return $this->book->alone(function () use ($scheme, $plan, $from, $copy, $raise, $country, $me): StayList {
            $this->dayFits($from, $country);
            StayList::query()->whereIn('state', ['draft', 'waiting'])->get()->contains(fn (StayList $l): bool => self::key($l->scheme, $l->plan) === self::key($scheme, $plan)) && throw new Refusal('A new list for the same people is being written already. Finish that one first.');
            $old = $copy === null ? null : StayList::query()->where('state', 'agreed')->findOrFail($copy);
            $list = StayList::create(['scheme' => $scheme, 'plan' => $plan, 'starts_on' => $from, 'from_id' => $old?->id, 'made_by' => $me->id]);

            if ($old !== null) {
                $active = StayItem::query()->where('active', true)->pluck('id')->all();
                StayListPrice::query()->where('list_id', $old->id)->whereIn('item_id', $active)->get()->each(fn (StayListPrice $p) => StayListPrice::create(['list_id' => $list->id, 'item_id' => $p->item_id, 'cents' => Money::raise($p->cents, $raise, 1)]));
            }

            $this->log->centre($me, 'stayprice.started', ['what' => self::name($list)]);

            return $list;
        });
    }

    /** @param  array<string, ?int>  $prices  By item. Null: no price */
    public function prices(string $id, array $prices, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $prices, $me): void {
            $list = $this->draft($id);
            $known = StayItem::query()->where('active', true)->whereKey(array_keys($prices))->pluck('id')->all();
            count($known) === count($prices) || throw new Refusal('Something on this page is not sold any more. Open the page again.');

            foreach ($prices as $item => $cents) {
                $this->put($list, (string) $item, $cents);
            }

            $this->touched($list, $me);
        });
    }

    /**
     * From a spreadsheet: a name, a price, and for something new how it is counted. All lines or none.
     *
     * @return int How many prices were taken
     */
    public function paste(string $id, string $text, StaffMember $me): int
    {
        return $this->book->alone(function () use ($id, $text, $me): int {
            $list = $this->draft($id);
            $items = StayItem::query()->where('active', true)->get()->toBase()->keyBy(fn (StayItem $i): string => mb_strtolower($i->name));
            $wrong = [];
            $rows = [];

            foreach (preg_split('/\R/', trim($text)) ?: [] as $n => $line) {
                if (trim($line) === '') {
                    continue;
                }

                $cells = array_map(trim(...), explode(str_contains($line, "\t") ? "\t" : ';', $line));
                $name = str($cells[0])->squish()->toString();
                $unit = array_search(mb_strtolower($cells[2] ?? ''), array_map(mb_strtolower(...), $this->rules->units), true);

                try {
                    $cents = Money::parse($cells[1] ?? '');
                } catch (InvalidArgumentException) {
                    // The first line of a spreadsheet often holds the names of the columns.
                    $n === 0 || $wrong[] = 'line '.($n + 1).': no price that we can read';

                    continue;
                }

                if ($name === '' || mb_strlen($name) > 100 || (! $items->has(mb_strtolower($name)) && $unit === false)) {
                    $wrong[] = 'line '.($n + 1).($name === '' ? ': no name' : ": \"{$name}\" is new, so write how it is counted");
                } elseif (isset($rows[mb_strtolower($name)])) {
                    $wrong[] = 'line '.($n + 1).": \"{$name}\" stands there twice";
                } else {
                    $rows[mb_strtolower($name)] = [$name, $cents, (string) $unit];
                }
            }

            $wrong === [] || throw new Refusal('Nothing was taken. Please look at '.implode('; ', array_slice($wrong, 0, 5)).(count($wrong) > 5 ? '; and '.(count($wrong) - 5).' more' : '').'.');
            $rows !== [] || throw new Refusal('No line with a name and a price was found.');
            count($rows) <= $this->rules->mostPrices || throw new Refusal("At most {$this->rules->mostPrices} lines at one time.");

            foreach ($rows as $key => [$name, $cents, $unit]) {
                $item = $items->get($key) ?? StayItem::create(['name' => $name, 'unit' => $unit, 'made_by' => $me->id]);
                $this->put($list, $item->id, $cents);
            }

            $this->touched($list, $me);

            return count($rows);
        });
    }

    public function send(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $list = $this->draft($id);
            StayListPrice::query()->where('list_id', $list->id)->exists() || throw new Refusal('This list is empty.');
            $list->update(['state' => 'waiting', 'sent_by' => $me->id, 'sent_at' => now(), 'back_words' => null]);
            $this->log->centre($me, 'stayprice.sent', ['what' => self::name($list)]);
        });
    }

    /** Somebody else looks, and says yes. */
    public function agree(string $id, Country $country, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $country, $me): void {
            $list = $this->waiting($id);
            in_array($me->id, [$list->made_by, $list->sent_by], true) && throw new Refusal('Somebody else has to say yes to your own list.');
            $list->starts_on >= $country->today()->toDateString() || throw new Refusal('The first day of this list is over. Send it back, and choose a later day.');
            $list->update(['state' => 'agreed', 'agreed_by' => $me->id, 'agreed_at' => now()]);
            $this->log->centre($me, 'stayprice.agreed', ['what' => self::name($list), 'day' => $list->starts_on]);
        });
    }

    public function sendBack(string $id, string $why, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $why, $me): void {
            $list = $this->waiting($id);
            $list->update(['state' => 'draft', 'sent_by' => null, 'sent_at' => null, 'back_words' => $why]);
            $this->log->centre($me, 'stayprice.back', ['what' => self::name($list), 'why' => $why]);
        });
    }

    public function day(string $id, string $from, Country $country, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $from, $country, $me): void {
            $list = $this->draft($id);
            $this->dayFits($from, $country);
            $list->update(['starts_on' => $from]);
            $this->touched($list, $me);
        });
    }

    public function drop(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $list = $this->draft($id);
            $list->update(['state' => 'dropped']);
            $this->log->centre($me, 'stayprice.dropped', ['what' => self::name($list)]);
        });
    }

    public function rule(string $who, string $way, ?int $percent, ?int $cents, StaffMember $me): void
    {
        DepositRule::create(['who' => $who, 'way' => $way, 'percent' => $way === 'part' ? $percent : null, 'cents' => $way === 'fixed' ? $cents : null, 'made_by' => $me->id]);
        $this->log->centre($me, 'stayprice.rule', ['who' => $who === 'own' ? 'people who pay themselves' : 'people with a medical aid']);
    }

    /**
     * The lists that count on a day: the newest one for each group of people.
     *
     * @return Collection<string, StayList> By group
     */
    public function onDay(string $day): Collection
    {
        return StayList::query()->where('state', 'agreed')->where('starts_on', '<=', $day)->orderBy('starts_on')->orderBy('agreed_at')->orderBy('id')->get()->toBase()->keyBy(fn (StayList $l): string => self::key($l->scheme, $l->plan));
    }

    /**
     * The list for one person: of the plan, else of the medical aid, else none. Never the list of somebody else without a word.
     *
     * @param  Collection<string, StayList>  $lists
     * @param  ?array{scheme: string, plan: string, member: string, dependant: string}  $aid
     */
    public static function fits(Collection $lists, ?array $aid): ?StayList
    {
        if ($aid === null) {
            return $lists->get(self::key(null, null));
        }

        return $lists->get(self::key($aid['scheme'], $aid['plan'])) ?? $lists->get(self::key($aid['scheme'], null));
    }

    public static function key(?string $scheme, ?string $plan): string
    {
        $plain = fn (?string $s): string => mb_strtolower(str($s ?? '')->squish()->toString());

        return $scheme === null ? 'own' : "aid|{$plain($scheme)}|{$plain($plan)}";
    }

    public static function name(StayList $l): string
    {
        return $l->scheme === null ? 'People who pay themselves' : $l->scheme.($l->plan === null ? '' : ", {$l->plan}");
    }

    private function put(StayList $list, string $item, ?int $cents): void
    {
        $line = StayListPrice::query()->where(['list_id' => $list->id, 'item_id' => $item])->first();

        match (true) {
            $cents === null => $line?->delete(),
            $line === null => StayListPrice::create(['list_id' => $list->id, 'item_id' => $item, 'cents' => $cents]),
            default => $line->update(['cents' => $cents]),
        };
    }

    /** Whoever changes prices counts as the one who made the list, so this person cannot say yes. */
    private function touched(StayList $list, StaffMember $me): void
    {
        $list->update(['made_by' => $me->id]);
        $this->log->centre($me, 'stayprice.changed', ['what' => self::name($list)]);
    }

    private function draft(string $id): StayList
    {
        $list = StayList::query()->findOrFail($id);

        return $list->state === 'draft' ? $list : throw new Refusal($list->state === 'waiting' ? 'This list waits for a yes. Take it back first.' : 'This list cannot be changed any more. Make a new one from it.');
    }

    private function waiting(string $id): StayList
    {
        $list = StayList::query()->findOrFail($id);

        return $list->state === 'waiting' ? $list : throw new Refusal('This list does not wait for a yes.');
    }

    private function fresh(string $name): void
    {
        StayItem::query()->where('active', true)->whereRaw('lower(name) = lower(?)', [$name])->exists() && throw new Refusal('Something with this name is there already.');
    }

    private function dayFits(string $day, Country $country): void
    {
        $today = $country->today();
        $day >= $today->toDateString() && $day <= $today->copy()->addYears(2)->toDateString() || throw new Refusal('Choose today or a later day, at most two years ahead. Prices of past days never change.');
    }
}
