<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePaper;
use App\GoingHome\HomeRules;
use App\GoingHome\HomeSheet;
use App\GoingHome\HomeSheetDesk;
use App\GoingHome\HomeText;
use App\GoingHome\HomeTold;
use App\GoingHome\HomeWords;
use App\Identity\Phone;
use App\StayMedicines\MedicineList;
use App\StayMedicines\OrderDesk;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who goes home. After DemoHospitalDay. Every word, sign and medicine is invented, no doctor has read them, and the second language is no translation.
 *
 * @phpstan-import-type Line from HomeText
 */
final readonly class DemoGoingHome
{
    public function __construct(private Updates $updates, private Team $team, private HomeSheetDesk $sheets, private HomeDesk $desk, private HomeRules $rules) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([HomeDesk::UPDATE, OrderDesk::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || in_array($centre->id, $row->first, true) || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $all = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $grace = $all->firstWhere('name', 'Sister Grace Moloi') ?? $owner;
        $doctor = $all->firstWhere('name', 'Dr Lindiwe Khumalo') ?? $owner;
        $thandi = $this->team->invite(Phone::madeUp(), 'Thandi Mokoena', ['discharge-coordinator'], $owner);
        $thandi->update(['status' => 'active']);
        $key = fn (): string => (string) str()->uuid();
        $line = $this->line(...);
        $chest = $this->sheets->save(null, 'Made-up example: after a lung infection', [
            $line('s1', 'why', 'Made-up example: your lung was ill.'), $line('s2', 'home', 'Walk a little, three times each day.'), $line('s3', 'home', 'Drink when you are thirsty. Rest when you are tired.'), $line('s4', 'home', 'Do not smoke. Ask others to smoke outside.'),
            $line('s5', 'now', 'You cannot get enough air when you sit still.'), $line('s6', 'now', 'You are confused, or nobody can wake you.'), $line('s7', 'call', 'The fever comes back.'), $line('s8', 'call', 'You feel worse than yesterday.'),
        ], $thandi);
        $this->sheets->sign($chest->id, $doctor);
        $this->sheets->save(null, 'Made-up example: after an operation on the belly', [$line('s1', 'home', 'Keep the wound dry.'), $line('s2', 'now', 'The wound bleeds and does not stop.'), $line('s3', 'call', 'The wound is red, hot or wet.')], $thandi);
        $this->words($chest, 'zu', $thandi, $grace);
        $stays = Stay::query()->with('patient')->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(7)->get()->all();

        if (count($stays) < 6) {
            return;
        }

        $today = $country->today();
        $page = fn (): array => [...$chest->lines, $line('p1', 'done', 'Made-up example: you got medicine into a vein for four days.'), $line('p2', 'next', 'A doctor listens to your lung.', $today->copy()->addDays(8)->toDateString()), $line('p3', 'contact', 'Ward A, day and night', phone: '011 555 0142')];
        $write = function (int $i, bool $signed) use ($stays, $chest, $page, $today, $key, $grace, $doctor): HomePaper {
            $this->desk->write($stays[$i]->id, $chest->id, $page(), $today->copy()->addDays(14)->toDateString(), $key(), $grace);
            $paper = HomePaper::query()->where('stay_id', $stays[$i]->id)->whereNull('signed_at')->sole();
            // No message from a demo.
            $signed && $paper->update(['signed_by' => $doctor->id, 'signed_at' => now()]);

            return $paper;
        };
        $tell = function (HomePaper $p, string $kind, array $body, int $ago, string $by, ?StaffMember $staff = null) use ($key): HomeTold {
            $l = new HomeTold(['paper_id' => $p->id, 'key' => $key(), 'kind' => $kind, 'body' => $body, 'by' => $by, 'staff_id' => $staff?->id]);
            $l->created_at = now()->subMinutes($ago);
            $l->save();

            return $l;
        };
        $mine = $write(1, true);
        $this->words($mine, 'zu', $thandi, $grace, ['title.done', 'p1', 'title.next', 'p2', 'title.contact', 'p3']);
        $tell($mine, 'heard', ['topic' => 'signs', 'words' => 'When I get no air I call the ambulance', 'who' => $stays[1]->patient->first_name, 'right' => true], 30, $grace->name, $grace);
        $tell($mine, 'said', ['topic' => 'medicines', 'words' => 'One tablet in the morning until they are finished'], 9, $stays[1]->patient->name());
        $write(0, false);
        $other = $write(3, true);
        $tell($other, 'heard', ['topic' => 'home', 'words' => 'I stay in bed the whole week', 'who' => 'Her sister', 'right' => false], 50, $grace->name, $grace);
        Stay::query()->whereKey([$stays[0]->id, $stays[1]->id, $stays[3]->id])->whereNull('ready_at')->update(['ready_at' => now()->subHour(), 'ready_by' => $doctor->id]);
        Stay::query()->whereKey($stays[4]->id)->update(['likely_on' => $today->copy()->addDay()->toDateString()]);
        MedicineList::query()->where('stay_id', $stays[1]->id)->whereNull('off_at')->exists() || MedicineList::create(['stay_id' => $stays[1]->id, 'patient_id' => $stays[1]->patient_id, 'made_by' => $doctor->id, 'key' => $key(), 'kind' => 'home', 'lines' => [
            ['state' => 'new', 'name' => 'Exampillin (made up)', 'how' => 'One tablet in the morning, until the box is empty', 'for' => 'For the lung'], ['state' => 'go', 'name' => 'Sampletin (made up)', 'how' => 'One tablet in the evening', 'for' => 'For the blood pressure, as before'], ['state' => 'stopped', 'name' => 'Oldazole (made up)', 'how' => '', 'for' => 'It does not go together with the new one'],
        ]]);

        // Who went home in the last days: most with a page, some without.
        foreach (Stay::query()->with('patient')->where('state', 'gone')->whereNotIn('way', ['died', 'mistake'])->where('ended_at', '>', now()->subDays(14))->orderByDesc('ended_at')->orderBy('id')->get() as $i => $s) {
            if ($i % 5 === 2 || $s->ended_at === null) {
                continue;
            }

            $old = new HomePaper(['stay_id' => $s->id, 'sheet_id' => $chest->id, 'key' => $key(), 'lines' => $page(), 'asks_until' => $today->copy()->addDays(7)->toDateString(), 'made_by' => $grace->id, 'signed_by' => $doctor->id, 'signed_at' => $s->ended_at->copy()->subHours(2)]);
            $old->created_at = $s->ended_at->copy()->subHours(4);
            $old->save();
            $ago = (int) $s->ended_at->diffInMinutes(now()) + 60;

            foreach ($i % 5 === 4 ? ['signs'] : array_keys($this->rules->topics) as $topic) {
                $tell($old, 'heard', ['topic' => $topic, 'words' => 'Made-up example', 'who' => $s->patient->first_name, 'right' => true], $ago, $grace->name, $grace);
            }

            $tell($old, 'given', ['words' => $s->patient->name(), 'lang' => 'en'], $ago, $grace->name, $grace);
            $i !== 0 || $tell($old, 'ask', ['words' => 'May I carry my little boy again?'], 25, $s->patient->name());
        }
    }

    /** @return Line */
    private function line(string $key, string $kind, string $words, ?string $day = null, ?string $phone = null): array
    {
        return ['key' => $key, 'kind' => $kind, 'words' => $words, ...($day === null ? [] : ['day' => $day, 'time' => '09:30']), ...($phone === null ? [] : ['phone' => $phone])];
    }

    /**
     * Not a translation. Each line says so.
     *
     * @param  ?list<string>  $only
     */
    private function words(HomeSheet|HomePaper $of, string $lang, StaffMember $by, StaffMember $check, ?array $only = null): void
    {
        $en = HomeText::english($of->lines, $this->rules->kinds);
        $en = $only === null ? $en : array_intersect_key($en, array_flip($only));
        HomeWords::create([$of instanceof HomeSheet ? 'sheet_id' : 'paper_id' => $of->id, 'lang' => $lang, 'body' => ['en' => $en, 'words' => array_map(fn (string $w): string => "[no translation, only a picture of one] {$w}", $en)], 'made_by' => $by->id, 'checked_by' => $check->id, 'checked_at' => Carbon::now()]);
    }
}
