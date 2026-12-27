<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FollowUps\FollowRules;
use App\FollowUps\HandOrder;
use App\Look\Looks;
use App\Messages\Messenger;

/** A finding that cannot wait always has one named person, in the same order as a result of the laboratory. */
final readonly class ImageHands
{
    public function __construct(private FollowRules $rules, private HandOrder $order, private Messenger $messenger, private Looks $looks) {}

    public function start(ImageOrder $picture, Centre $centre): bool
    {
        return $this->hand($picture, $centre, []);
    }

    /** Called every few minutes, until somebody has confirmed it. Also when the switch was turned off in between. */
    public function pass(Centre $centre): int
    {
        if ($centre->practice_of !== null) {
            return 0;
        }

        $passed = 0;

        foreach (ImageOrder::query()->where('call', 'open')->where(fn ($q) => $q->whereNull('holder_at')->orWhere('holder_at', '<=', now()->subMinutes($this->rules->handMinutes)))->orderByRaw('holder_at nulls first')->limit(50)->lockForUpdate()->get() as $picture) {
            $had = array_values(PictureHand::query()->where('order_id', $picture->id)->where('created_at', '>=', $picture->reported_at)->orderBy('id')->get()->map(fn (PictureHand $h): string => $h->staff_id)->all());
            count($had) >= $this->rules->mostHands || ! $this->hand($picture, $centre, $had) || $passed++;
        }

        return $passed;
    }

    /** @return list<array{name: string, why: string, at: string}> */
    public function story(ImageOrder $picture, Country $country): array
    {
        $hands = PictureHand::query()->where('order_id', $picture->id)->orderBy('id')->get();
        $names = StaffMember::query()->whereKey($hands->pluck('staff_id')->unique()->all())->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);

        return array_values($hands->map(fn (PictureHand $h): array => ['name' => (string) $names->get($h->staff_id), 'why' => $this->rules->handWords[$h->why], 'at' => $h->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all());
    }

    /** @param  list<string>  $had */
    private function hand(ImageOrder $picture, Centre $centre, array $had): bool
    {
        $next = $this->order->next($picture->ordered_by, Country::of($centre->country), $had, [Ability::OrderImages, Ability::ShowResults]);

        if ($next === null) {
            return false;
        }

        PictureHand::create(['order_id' => $picture->id, 'staff_id' => $next['who']->id, 'why' => $next['why']]);
        $picture->update(['holder_id' => $next['who']->id, 'holder_at' => now()]);
        ImageLine::create(['order_id' => $picture->id, 'words' => "With {$next['who']->name} now. {$this->rules->handWords[$next['why']]}", 'actor' => 'The program']);
        $next['who']->phone === '' || $this->messenger->toStaff('result_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.imaging.order', $picture->id)], $next['who']->phone);

        return true;
    }
}
