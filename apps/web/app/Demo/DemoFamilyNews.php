<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\FamilyLook;
use App\Wards\FamilyNews;
use App\Wards\NewsDesk;
use App\Wards\Relative;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Support\Facades\DB;

/** Who may be told, two weeks of news, and times for visits. Every person, number and time is made up. After DemoWards. */
final readonly class DemoFamilyNews
{
    public function __construct(private Updates $updates, private NewsDesk $desk) {}

    /** @param  string  $phone  Of somebody of the family. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => NewsDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $today = $country->today();
        $wards = Ward::query()->pluck('id', 'name');
        $this->desk->times(null, [['days' => [1, 2, 3, 4, 5], 'from' => '15:00', 'until' => '16:00'], ['days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '18:30', 'until' => '19:30']], 2, "Made-up example. Please come through the main door.\nSmall children: ask the ward first.", $owner);
        $this->desk->times((string) $wards['Mothers'], [['days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '10:00', 'until' => '20:00']], 1, 'Made-up example. One person may stay all day.', $owner);
        $this->desk->addBreak((string) $wards['Ward B'], $today->copy()->addDays(3)->toDateString(), $today->copy()->addDays(4)->toDateString(), 'We paint the hall. Please come only in the evening.', $centre, $owner);
        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(4)->get()->all();
        $people = [['Themba Dlamini', 'son', ['here', 'home', 'word']], ['Lena van Zyl', 'daughter', ['here', 'word']], ['Aisha Ismail', 'wife', ['here']]];

        foreach ($people as $i => [$name, $who, $topics]) {
            if (! isset($stays[$i])) {
                break;
            }

            $person = $this->desk->add($stays[$i], ['name' => $name, 'phone' => (string) ($i === 0 && $phone !== '' ? Phone::from($phone) : Phone::madeUp()), 'who' => $who], $topics, $i === 2 ? 'hospital' : 'paper', $i === 2 ? 'Made-up example: decided by Dr Themba Zulu, the patient was asleep' : 'Made-up example: folder at the desk', $owner);
            $i === 0 ? $this->past($person, $stays[$i], $owner) : null;
        }

        $plan = StayPlan::query()->where('state', 'planned')->where('day', '>=', $today->toDateString())->orderByDesc('day')->orderBy('id')->first();
        $plan === null || $this->desk->add($plan, ['name' => 'Bongani Sibiya', 'phone' => (string) Phone::madeUp(), 'who' => 'brother'], ['here'], 'app', null, null);
    }

    private function past(Relative $person, Stay $stay, StaffMember $owner): void
    {
        foreach ([['here', null, 90], ['word', 'He ate well and asked for his radio.', 66], ['moved', null, 42], ['word', 'A quiet night. He sends greetings to all of you.', 20], ['home', null, 5]] as [$kind, $words, $hours]) {
            $news = new FamilyNews(['relative_id' => $person->id, 'stay_id' => $stay->id, 'kind' => $kind, 'words' => $words, 'made_by' => $owner->id]);
            $news->created_at = now()->subHours($hours);
            $news->save();
            $look = new FamilyLook(['relative_id' => $person->id, 'fits' => true]);
            $look->created_at = now()->subHours($hours)->addMinutes(25);
            $look->save();
        }
    }
}
