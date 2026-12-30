<?php

declare(strict_types=1);

namespace App\Demo;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\LocalRules\CountryForm;
use App\LocalRules\LocalRules;
use App\LocalRules\PaperDesk;
use App\LocalRules\RegisterLook;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** A made-up paper, and made-up numbers. No country asks for this paper. */
final readonly class DemoLocalRules
{
    private const string TITLE = 'Made-up example: fit to travel';

    public function __construct(private Updates $updates, private LocalRules $rules, private PaperDesk $papers, private Team $team) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => LocalRules::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $form = CountryForm::query()->where(['country' => $country->code, 'title' => self::TITLE])->whereNull('off_at')->first() ?? $this->form($country);
        $today = $country->today();

        foreach ([['Dr Sipho Nkosi', 'doctor-and-solo-gp'], ['Sister Thandi Zulu', 'nurse'], ['Sister Anele Botha', 'nurse'], ['Lerato Mabaso', 'practice-manager']] as [$name, $role]) {
            StaffMember::query()->get()->contains(fn (StaffMember $m): bool => $m->name === $name) || $this->team->invite(Phone::madeUp(), $name, [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $people = StaffMember::query()->where('status', 'active')->whereKeyNot($owner->id)->orderBy('id')->get()->filter(fn (StaffMember $m): bool => array_intersect($m->roles, $this->rules->register) !== [])->values();
        $digits = preg_replace_callback('/\d+/', fn (array $m): string => str_pad('7', strlen($m[0]), '4', STR_PAD_LEFT), $country->offices['council']['example']);

        foreach ($people as $i => $m) {
            $i % 3 === 2 || RegisterLook::create(['staff_member_id' => $m->id, 'result' => 'yes', 'body' => ['number' => (string) $digits, 'how' => 'Made-up example: page of the council', 'words' => null], 'looked_on' => $today->copy()->subDays(20 + $i)->toDateString(), 'until' => $today->copy()->addDays($i % 3 === 0 ? 210 : 25)->toDateString(), 'made_by' => $owner->id]);
        }

        $patient = Patient::query()->where('unchecked', false)->orderBy('file_number')->first();
        $doctor = StaffMember::query()->where('status', 'active')->orderBy('id')->get()->first(fn (StaffMember $m): bool => $m->may(Ability::SignLocalAsDoctor));
        $patient === null || $doctor === null || $this->papers->sign($form->id, $patient, ['f0' => $today->copy()->addDays(9)->toDateString(), 'f1' => 'Train', 'f2' => true, 'f3' => ''], (string) str()->uuid(), $centre, $doctor);
        DB::table('country_pilots')->where('country', $country->code)->whereNull('off_at')->exists() || DB::table('country_pilots')->insert(['country' => $country->code, 'for_centre_id' => $centre->id, 'by' => 'Demo', 'created_at' => now()]);
    }

    private function form(Country $country): CountryForm
    {
        [$writer, $reader] = array_map(fn (string $n): HqMember => HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from($country->test ? Phone::demo($n) : "080000{$n}"))->id], ['name' => $n === '9998' ? 'Made-up Writer' : 'Made-up Reader', 'role' => 'hq-country-manager']), ['9998', '9997']);

        return CountryForm::create(['country' => $country->code, 'title' => self::TITLE, 'who' => 'doctor', 'source' => 'Made up for tests. No country asks for this paper', 'made_by' => $writer->id, 'by' => $writer->name, 'checked_id' => $reader->id, 'checked_by' => $reader->name, 'expert' => 'Made-up Person', 'expert_is' => 'nurse in a made-up clinic', 'read_on' => $country->today()->toDateString(), 'checked_at' => now(), 'fields' => [
            ['key' => 'f0', 'label' => 'Day of the trip', 'kind' => 'date', 'must' => true, 'options' => []], ['key' => 'f1', 'label' => 'How does the person travel?', 'kind' => 'choice', 'must' => true, 'options' => ['Bus', 'Train', 'Plane']],
            ['key' => 'f2', 'label' => 'I have seen the person today', 'kind' => 'tick', 'must' => true, 'options' => []], ['key' => 'f3', 'label' => 'What has to be ready on the way?', 'kind' => 'long', 'must' => false, 'options' => []],
        ]]);
    }
}
