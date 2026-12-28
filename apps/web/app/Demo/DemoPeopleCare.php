<?php

declare(strict_types=1);

namespace App\Demo;

use App\Births\Birth;
use App\Births\BirthBaby;
use App\Births\BirthBook;
use App\Births\BirthCheck;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Counsel\CounselBook;
use App\Counsel\ExtraLock;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Rounds\Round;
use App\Rounds\RoundBook;
use App\Rounds\RoundLine;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Made-up talks, births and home visits. The owner gets the roles, so one person can show all of it. */
final readonly class DemoPeopleCare
{
    public function __construct(private Updates $updates, private PatientBook $patients, private CounselBook $counsel, private BirthBook $births, private RoundBook $rounds, private Team $team) {}

    /** @param  string  $walker  Phone of a health worker. Empty: somebody made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $walker): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([CounselBook::UPDATE, BirthBook::UPDATE, RoundBook::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $owner->update(['roles' => ['centre-owner', 'counsellor-psychologist-or-social-worker', 'midwife']]);
        $this->team->invite(($walker === '' ? Phone::madeUp() : Phone::from($walker)), 'Sizwe Mthembu', ['community-health-worker'], $owner);
        $sizwe = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Sizwe Mthembu');
        $sizwe->update(['status' => 'active']);
        $new = fn (string $first, string $last, string $born, string $sex, string $phone): Patient => $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, $phone, 'cash', null, 'yes'), [], 40, $owner);
        $this->talks($country, $owner, $new);
        $this->babies($country, $owner, $new);
        $this->homes($country, $owner, $sizwe, $new);
    }

    /** @param  callable(string, string, string, string, string): Patient  $new */
    private function talks(Country $country, StaffMember $me, callable $new): void
    {
        $today = $country->today();
        $day = fn (int $n): string => $today->copy()->addDays($n)->toDateString();
        $id = fn (): string => (string) str()->uuid();
        $yes = ['by' => 'patient', 'because' => ''];

        foreach ([['Palesa', 'Mokoena', '1998-05-12', 'female', Phone::demo('0201'), [-34, -20, -6], 0, true], ['Themba', 'Ngcobo', '1984-09-30', 'male', Phone::demo('0202'), [-70, -40, -12], 6, false], ['Fatima', 'Adams', '1971-01-08', 'female', Phone::demo('0203'), [-3], 11, false]] as [$first, $last, $born, $sex, $phone, $talks, $next, $plan]) {
            $room = $this->counsel->begin($new($first, $last, $born, $sex, $phone), $yes, $id(), $country, $me);
            ExtraLock::inside($me, function () use ($room, $talks, $next, $plan, $day, $id, $country, $me): void {
                foreach ($talks as $i => $ago) {
                    $this->counsel->talk($room, $day($ago), [
                        'told' => ['Sleeps badly since the move. Feels alone in the evenings, and misses her sister.', 'Two better weeks. Went to church again and met a friend.', 'A hard week at work. The evenings are the worst time.'][$i],
                        'think' => 'Made-up example for this demo.', 'plan' => ['Walk each evening before dark. Write down good moments.', 'Go on like this. Call the sister on Sundays.', 'Talk again soon, and make a safety plan together.'][$i],
                    ], $day($next), null, '', $id(), $country, $me);
                }

                $plan && $this->counsel->safety($room, ['helps' => "Walk to the shop and back\nMusic of her mother", 'agreed' => 'She does not stay alone in the evenings of this week. Her sister keeps the tablets.', 'worse' => 'She calls her sister at once, then the helpline.', 'people' => [['name' => 'Lindiwe, her sister', 'phone' => '072 555 0299']]], $day($next), true, '', $id(), $country, $me);
            });
        }
    }

    /** @param  callable(string, string, string, string, string): Patient  $new */
    private function babies(Country $country, StaffMember $me, callable $new): void
    {
        $today = $country->today();
        $id = fn (): string => (string) str()->uuid();
        $about = fn (string $time, string $way, int $weeks): array => ['time' => $time, 'place' => 'here', 'way' => $way, 'weeks' => $weeks, 'loss' => 250, 'words' => ''];
        $baby = fn (string $name, string $sex, int $weight, bool $died = false): array => ['name' => $name, 'sex' => $sex, 'weight' => $weight, 'length' => 50, 'head' => 34, 'apgar' => $died ? [null, null, null] : [8, 9, 10], 'died' => $died, 'words' => ''];
        $day = fn (int $ago): string => $today->copy()->subDays($ago)->toDateString();
        $mothers = [
            ['Nandi', 'Zulu', '1996-02-19', Phone::demo('0211'), 4, 'vaginal', 39, [$baby('Lwazi', 'male', 3250)]], ['Chantel', 'Jacobs', '1990-07-03', Phone::demo('0212'), 1, 'caesarean', 38, [$baby('Mia', 'female', 2980), $baby('Zoe', 'female', 2840)]],
            ['Refilwe', 'Molefe', '2001-11-25', Phone::demo('0213'), 20, 'vaginal', 40, [$baby('Kagiso', 'male', 3510)]], ['Anna', 'Smit', '1987-04-09', Phone::demo('0214'), 9, 'vaginal', 33, [$baby('Emma', 'female', 1900, true)]],
        ];

        foreach ($mothers as [$first, $last, $born, $phone, $ago, $way, $weeks, $babies]) {
            $birth = $this->births->birth($new($first, $last, $born, 'female', $phone), $day($ago), $about('04:20', $way, $weeks), $babies, $id(), $country, $me);

            foreach ([null, ...BirthBaby::query()->where('birth_id', $birth->id)->get()->filter(fn (BirthBaby $b): bool => $b->about['died'] === null)->pluck('id')->all()] as $who) {
                $items = $who === null ? ['bleeding', 'womb', 'wound', 'legs', 'breasts', 'water', 'feeling'] : ['feeds', 'breathing', 'colour', 'cord', 'eyes', 'nappies', 'warm'];
                $this->births->check($birth, $who, 'first', $day($ago), ['items' => array_fill_keys($items, 'fine'), 'signs' => [], 'words' => ''], $id(), $country, $me);
                $ago > 6 && $this->births->check($birth, $who, 'week', $day($ago - 5), ['items' => array_fill_keys($items, 'fine'), 'signs' => [], 'words' => ''], $id(), $country, $me);
            }
        }

        // A sign that nobody has answered yet.
        $lwazi = BirthBaby::query()->get()->firstOrFail(fn (BirthBaby $b): bool => $b->about['name'] === 'Lwazi');
        $this->births->check(Birth::query()->findOrFail($lwazi->birth_id), $lwazi->id, 'week', $day(0), ['items' => ['feeds' => 'fine', 'breathing' => 'fine', 'colour' => 'not', 'cord' => 'fine', 'eyes' => 'fine', 'nappies' => 'fine', 'warm' => 'fine'], 'signs' => ['yellow'], 'words' => 'Face and chest are yellow.'], $id(), $country, $me);

        // Older ones, straight into the table, for the chart.
        foreach ([[40, 3], [66, 4], [97, 2], [128, 3]] as [$ago, $many]) {
            for ($i = 0; $i < $many; $i++) {
                $old = Birth::create(['patient_id' => Patient::query()->orderBy('file_number')->where('sex', 'female')->firstOrFail()->id, 'born_on' => $day($ago + 25 + $i), 'about' => $about('10:00', $i % 3 === 0 ? 'caesarean' : 'vaginal', 39), 'made_by' => $me->id, 'key' => $id()]);
                $i > 0 && BirthCheck::create(['birth_id' => $old->id, 'moment' => 'week', 'day' => $day($ago + 20 + $i), 'body' => ['items' => [], 'signs' => [], 'words' => ''], 'made_by' => $me->id, 'key' => $id()]);
            }
        }
    }

    /** @param  callable(string, string, string, string, string): Patient  $new */
    private function homes(Country $country, StaffMember $me, StaffMember $sizwe, callable $new): void
    {
        $today = $country->today();
        $id = fn (): string => (string) str()->uuid();
        $task = fn (string ...$k): array => array_map(fn (string $x): array => ['key' => $x, 'title' => ['talk' => 'Ask how it goes, and listen', 'medicine' => 'Ask if the medicine is taken as the clinic said', 'count' => 'Look how much medicine is left', 'booklet' => 'Look into the Road to Health booklet', 'invite' => 'Ask to come to the clinic', 'home' => 'Look if the home is safe: falls, water, food'][$x]], array_values($k));
        $people = [
            [$new('Gogo Maria', 'Sithole', '1944-06-01', 'female', Phone::demo('0221')), '14 Mahlangu Street, blue gate', 'She lives alone since May', 'The dog is friendly', $task('talk', 'medicine', 'home')],
            [$new('Joseph', 'Tau', '1959-03-17', 'male', Phone::demo('0222')), '3 Kgosi Road, behind the church', 'He missed two visits', '', $task('talk', 'medicine', 'invite')],
            [$new('Lebo', 'Phiri', '1999-12-05', 'female', Phone::demo('0223')), '88 Moroka Street, flat 4', 'First weeks with the baby', '', $task('talk', 'booklet')],
        ];

        foreach ($people as [$patient, $address, $why, $careful, $tasks]) {
            $this->rounds->plan($patient, $sizwe->id, $today->toDateString(), ['address' => $address, 'why' => $why, 'careful' => $careful, 'tasks' => $tasks], $id(), $country, $me);
        }

        // Visits of the last two weeks, always the same ones.
        for ($ago = 13; $ago >= 1; $ago--) {
            $on = $today->copy()->subDays($ago);

            for ($i = 0; $i < ($on->isWeekend() ? 0 : 2 + $ago % 3); $i++) {
                [$patient, $address, $why, $careful, $tasks] = $people[($ago + $i) % 3];
                $state = ($ago + $i) % 7 === 0 ? 'away' : 'done';
                $need = $ago === 1 && $i === 0;
                $round = Round::create(['patient_id' => $patient->id, 'staff_member_id' => $sizwe->id, 'day' => $on->toDateString(), 'state' => $state, 'need' => $need ? 'soon' : 'none', 'about' => ['address' => $address, 'why' => $why, 'careful' => $careful, 'tasks' => $tasks], 'made_by' => $me->id, 'key' => $id()]);
                RoundLine::create(['round_id' => $round->id, 'body' => ['state' => $state, 'tasks' => $state === 'done' ? array_fill_keys(array_column($tasks, 'key'), 'done') : [], 'words' => $need ? 'Tablets for the blood pressure are finished since Monday.' : '', 'need' => $need ? 'soon' : 'none'], 'made_by' => $sizwe->id, 'key' => $id(), 'at' => $on->copy()->setTime(9 + $i, 20)]);
            }
        }

        // The weekend can be yesterday: then nothing would need the clinic in the demo.
        Round::query()->where('need', 'soon')->exists() || tap(Round::query()->where('state', 'done')->orderByDesc('day')->firstOrFail(), function (Round $r) use ($sizwe, $id): void {
            $r->update(['need' => 'soon']);
            RoundLine::create(['round_id' => $r->id, 'body' => ['state' => 'done', 'tasks' => [], 'words' => 'Tablets for the blood pressure are finished since Monday.', 'need' => 'soon'], 'made_by' => $sizwe->id, 'key' => $id(), 'at' => now()->subDay()]);
        });
    }
}
