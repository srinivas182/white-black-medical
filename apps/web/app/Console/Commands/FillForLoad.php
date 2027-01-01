<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Activity\Activity;
use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\Payment;
use App\Centres\Centre;
use App\Centres\OpenCentre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Lab\LabOrder;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabSetup;
use App\Lab\LabWork;
use App\Messages\CentreMessage;
use App\Notes\Note;
use App\Packages\Invoice;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\UpdateRules;
use Illuminate\Auth\SessionGuard;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Session\Session;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Many made-up centres for the load test. Only for a database that ends in "_load", so it can never hit a real one.
 * Writes signed-in sessions for tools/load.mjs. See docs/testing/load.md.
 */
#[Signature('load:fill {centres=300 : How many} {--patients=200 : In each} {--big=30000 : Patients in the first one} {--mix : Small, middle, large and laboratories, with messages, notes and a log, and every new function on} {--out= : File for the sessions}')]
#[Description('Fill a load test database with made-up centres')]
final class FillForLoad extends Command
{
    private const array FIRST = ['Sipho', 'Lerato', 'Johan', 'Ayesha', 'Nomsa', 'Kagiso', 'Pieter', 'Zanele', 'Thabiso', 'Fatima', 'Anele', 'Busisiwe', 'Chris', 'Dineo', 'Elsa', 'Gugu', 'Hendrik'];

    private const array LAST = ['Khumalo', 'Botha', 'Patel', 'Dlamini', 'Molefe', 'Naidoo', 'Mbeki', 'Jacobs', 'Zulu', 'Nkosi', 'van Wyk', 'Mokoena', 'Sithole'];

    /** Of 100 centres in the mix: how many, which package, how many patients. Our own choice, no real numbers exist yet. */
    private const array MIX = [['many' => 60, 'package' => 'solo-gp', 'patients' => 150], ['many' => 30, 'package' => 'centre', 'patients' => 500], ['many' => 7, 'package' => 'hospital', 'patients' => 2_000], ['many' => 3, 'package' => 'diagnostics', 'patients' => 800]];

    public function handle(OpenCentre $opener, CentreContext $context, PatientBook $book, SessionManager $sessions, Encrypter $lock): int
    {
        if (app()->isProduction() || ! str_ends_with((string) DB::connection()->getDatabaseName(), '_load')) {
            $this->components->error('Only for a database with a name that ends in "_load".');

            return self::FAILURE;
        }

        $hq = HqMember::query()->first() ?? HqMember::create(['account_id' => Account::forPhone(Phone::from('0820000001'))->id, 'name' => 'Load Test', 'role' => 'hq-super-admin']);
        $out = [];
        $before = Centre::query()->count();
        $mix = (bool) $this->option('mix');
        $mix && $this->everythingOn();

        for ($i = $before; $i < $before + (int) $this->argument('centres'); $i++) {
            $phone = '06'.str_pad((string) $i, 8, '1', STR_PAD_LEFT);
            $size = $mix ? self::size($i) : ['package' => 'centre', 'patients' => (int) $this->option('patients')];
            $centre = $opener->open("Load {$i}", $size['package'], Phone::from($phone), 'Dr Load '.$i, $hq);
            $context->run($centre->id, function () use ($centre, $book, $i, $size, $mix): void {
                $owner = StaffMember::query()->sole();
                $owner->update(['status' => 'active', 'roles' => ['centre-owner', 'doctor-and-solo-gp']]);
                $service = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'exempt']);
                $this->people($centre, $owner, $service, $book, $i === 0 ? (int) $this->option('big') : $size['patients'], $mix);
                $size['package'] === 'diagnostics' && $this->tests($centre, $owner);
            });
            $this->invoices($centre, $i);
            $account = Account::forPhone(Phone::from($phone));
            $out[] = ['centre' => $centre->id, 'cookie' => $this->session($sessions, $lock, $account, $centre), 'package' => $size['package'], 'patient' => $context->run($centre->id, fn (): string => Patient::query()->firstOrFail()->id)];
            $i % 25 === 0 && $this->components->info("Centre {$i}");
        }

        // With 0 centres: somebody of HQ, and a phone in one centre of each size, for --each in tools/load.mjs.
        if ((int) $this->argument('centres') === 0) {
            $out[] = ['centre' => '', 'package' => 'hq', 'patient' => '', 'cookie' => $this->session($sessions, $lock, Account::query()->findOrFail($hq->account_id), null)];

            foreach (Centre::query()->oldest()->oldest('id')->get()->unique('package') as $centre) {
                $account = Account::query()->findOrFail($context->run($centre->id, fn (): string => (string) StaffMember::query()->firstOrFail()->account_id));
                $token = $account->createToken('Load', ['app'], now()->addDay());
                $token->accessToken->forceFill(['second_step_at' => now()])->save();
                $out[] = ['centre' => $centre->id, 'package' => "phone, {$centre->package}", 'cookie' => '', 'patient' => $context->run($centre->id, fn (): string => Patient::query()->firstOrFail()->id), 'token' => $token->plainTextToken];
            }
        }

        $file = (string) $this->option('out');
        $file === '' || file_put_contents($file, json_encode($out, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function people(Centre $centre, StaffMember $owner, Service $service, PatientBook $book, int $many, bool $more = false): void
    {
        $now = Carbon::now(Country::zone());
        $fixed = ['centre_id' => $centre->id, 'created_at' => now(), 'updated_at' => now()];
        [$number, $receipt] = [0, 0];

        for ($from = 0; $from < $many; $from += 500) {
            [$patients, $visits, $bills, $lines, $payments, $activities, $messages, $notes] = [[], [], [], [], [], [], [], []];

            for ($n = $from; $n < min($many, $from + 500); $n++) {
                $details = new PatientDetails(self::FIRST[$n % 17], self::LAST[intdiv($n, 17) % 13].($n > 221 ? ' '.chr(65 + $n % 26).chr(97 + intdiv($n, 26) % 26) : ''), $now->copy()->subDays(1_000 + $n * 7 % 28_000)->toDateString(), $n % 2 ? 'female' : 'male', 'none', null, '+277'.str_pad((string) $n, 8, '3', STR_PAD_LEFT), 'cash', null);
                $id = (string) str()->uuid7();
                $patients[] = [...(new Patient([...$book->columns($details), 'file_number' => $n + 1, 'registered_by' => $owner->id]))->getAttributes(), 'id' => $id, ...$fixed];

                $more && $notes[] = [...(new Note(['patient_id' => $id, 'visit_id' => null, 'written_by' => $owner->id, 'body' => ['said' => str_repeat('Made up for the load test. ', 12)], 'closed' => true, 'about_day' => $now->toDateString(), 'key' => (string) str()->uuid()]))->getAttributes(), 'id' => (string) str()->uuid7(), 'centre_id' => $centre->id, 'created_at' => now()];

                // Three visits each, two of them paid. The newest fall on today.
                for ($v = 0; $v < 3; $v++) {
                    // Nobody can see two patients at once, not here either: 120 short visits a day, the newest first.
                    $slot = $n < 40 && $v === 0 ? $n : 120 + $n * 3 + $v;
                    $ago = intdiv($slot, 120);
                    $starts = $now->copy()->subDays($ago)->setTime(8, 0)->addMinutes($slot % 120 * 5);
                    $visits[] = ['id' => (string) str()->uuid7(), 'patient_id' => $id, 'staff_member_id' => $owner->id, 'service_id' => $service->id, 'starts_at' => $starts->copy()->utc(), 'ends_at' => $starts->copy()->addMinutes(5)->utc(), 'state' => $ago === 0 ? 'booked' : 'done', 'key' => (string) str()->uuid(), ...$fixed];

                    if ($more) {
                        foreach (['visit.booked', 'patient.opened'] as $action) {
                            $activities[] = [...(new Activity(['staff_member_id' => $owner->id, 'patient_id' => $id, 'actor' => $owner->name, 'action' => $action, 'details' => ['person' => 'Load']]))->getAttributes(), 'centre_id' => $centre->id, 'created_at' => $starts->copy()->utc()];
                        }

                        $messages[] = [...(new CentreMessage(['template' => 'visit_reminder', 'phone' => $details->phone, 'values' => ['centre' => 'Load', 'day' => $starts->toDateString()], 'ways' => ['sms'], 'way' => 'sms', 'state' => 'sent', 'patient_id' => $id]))->getAttributes(), 'id' => (string) str()->uuid7(), 'centre_id' => $centre->id, 'created_at' => $starts->copy()->utc(), 'updated_at' => $starts->copy()->utc()];
                    }

                    if ($v === 2 || $ago === 0) {
                        continue;
                    }

                    $bill = (string) str()->uuid7();
                    $day = $starts->toDateString();
                    $bills[] = [...(new Bill(['number' => ++$number, 'patient_id' => $id, 'staff_member_id' => $owner->id, 'payer' => 'cash', 'day' => $day, 'total_cents' => 52_000, 'vat_cents' => 0, 'discount_cents' => 0, 'details' => ['patient' => 'Load'], 'key' => (string) str()->uuid(), 'made_by' => $owner->id]))->getAttributes(), 'id' => $bill, 'centre_id' => $centre->id, 'created_at' => now()];
                    $lines[] = ['bill_id' => $bill, 'service_id' => $service->id, 'name' => 'Doctor visit', 'quantity' => 1, 'price_cents' => 52_000, 'discount_cents' => 0, 'amount_cents' => 52_000, 'vat_kind' => 'exempt', 'vat_rate' => 0, 'vat_cents' => 0];
                    $payments[] = [...(new Payment(['bill_id' => $bill, 'number' => ++$receipt, 'way' => 'card', 'amount_cents' => 52_000, 'day' => $day, 'key' => (string) str()->uuid(), 'received_by' => $owner->id]))->getAttributes(), 'id' => (string) str()->uuid7(), 'centre_id' => $centre->id, 'created_at' => now()];
                }
            }

            foreach (['patients' => $patients, 'visits' => $visits, 'bills' => $bills, 'bill_lines' => array_map(fn (array $l): array => [...(new BillLine($l))->getAttributes(), 'centre_id' => $centre->id], $lines), 'payments' => $payments, 'activities' => $activities, 'messages' => $messages, 'notes' => $notes] as $table => $rows) {
                foreach (array_chunk($rows, 500) as $some) {
                    DB::table($table)->insert($some);
                }
            }
        }
    }

    /** @return array{package: string, patients: int} The same number gives the same size, so a second run goes on with the mix */
    private static function size(int $i): array
    {
        // 37 and 100 share no part, so each hundred holds the whole mix, well stirred.
        $place = $i * 37 % 100;

        foreach (self::MIX as $m) {
            if (($place -= $m['many']) < 0) {
                return ['package' => $m['package'], 'patients' => $m['patients']];
            }
        }

        throw new LogicException('The mix has to be 100.');
    }

    /** As on a day when every centre has every function: the most work that a page and a job can have. */
    private function everythingOn(): void
    {
        foreach (app(UpdateRules::class)->all as $u) {
            Update::query()->updateOrCreate(['key' => $u['key']], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        }
    }

    /** Three tests of each patient of a laboratory, released, and 30 on the bench. */
    private function tests(Centre $centre, StaffMember $owner): void
    {
        $owner->update(['roles' => [...$owner->roles, 'lab-technologist']]);
        $country = Country::of($centre->country);
        $lab = app(LabSetup::class)->place(null, 'Our own laboratory', true, '', true, $owner);
        $test = app(LabSetup::class)->test(null, ['lab_id' => $lab->id, 'name' => 'Sugar', 'tube' => 'grey', 'keep' => 'room', 'hours' => 4, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => false], $country, $owner);
        app(LabSetup::class)->parts($test, [['name' => 'Sugar', 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '0', 'most' => '60', 'ranges' => [['sex' => 'any', 'from' => 0, 'to' => null, 'low' => '3.9', 'high' => '6.0', 'callLow' => '', 'callHigh' => '']]]], 60, null, $country, $owner);
        $key = array_column($test->refresh()->parts ?? [], 'key')[0];
        $n = 0;

        Patient::query()->select('id')->orderBy('file_number')->chunk(200, function ($some) use ($centre, $owner, $lab, $test, $key, &$n): void {
            [$orders, $samples, $works, $results] = [[], [], [], []];

            foreach ($some as $p) {
                for ($i = 0; $i < 3; $i++) {
                    $came = now()->subMinutes(20 + 60 * $n);
                    [$order, $sample, $work, $result] = array_map(fn (): string => (string) str()->uuid7(), range(1, 4));
                    $done = $n++ >= 30;
                    $all = ['centre_id' => $centre->id, 'created_at' => $came];
                    $orders[] = [...(new LabOrder(['number' => $n, 'patient_id' => $p->id, 'about' => ['reason' => 'Load'], 'urgent' => false, 'in_app' => false, 'ordered_by' => $owner->id, 'key' => (string) str()->uuid()]))->getAttributes(), 'id' => $order, ...$all, 'updated_at' => $came];
                    $samples[] = [...(new LabSample(['order_id' => $order, 'patient_id' => $p->id, 'lab_id' => $lab->id, 'tests' => ['Sugar'], 'test_ids' => [$test->id], 'tube' => 'grey', 'keep' => 'room', 'hours' => 4, 'state' => 'here', 'code' => 'L'.$n, 'taken_by' => $owner->id, 'taken_at' => $came, 'here_at' => $came]))->getAttributes(), 'id' => $sample, ...$all, 'updated_at' => $came];
                    $works[] = [...(new LabWork(['sample_id' => $sample, 'patient_id' => $p->id, 'test_id' => $test->id, 'test' => 'Sugar', 'ordered_by' => $owner->id, 'urgent' => false, 'careful' => false, 'state' => $done ? 'out' : 'todo', 'came_at' => $came, 'version' => $done ? 1 : 0, 'result_id' => $done ? $result : null, 'released_id' => $done ? $result : null, 'typed_by' => $done ? $owner->id : null, 'typed_at' => $done ? $came : null, 'released_at' => $done ? $came : null, 'first_out_at' => $done ? $came : null, 'seen_by' => $done ? $owner->id : null, 'seen_at' => $done ? $came : null]))->getAttributes(), 'id' => $work, ...$all, 'updated_at' => $came];
                    $done && $results[] = [...(new LabResult(['work_id' => $work, 'version' => 1, 'values' => [['key' => $key, 'name' => 'Sugar', 'unit' => 'mmol/l', 'kind' => 'number', 'value' => '5.1', 'low' => '3.9', 'high' => '6.0', 'flag' => '']], 'typed_by' => $owner->id]))->getAttributes(), 'id' => $result, ...$all];
                }
            }

            foreach (['lab_orders' => $orders, 'lab_samples' => $samples, 'lab_works' => $works, 'lab_results' => $results] as $table => $rows) {
                foreach (array_chunk($rows, 300) as $part) {
                    DB::table($table)->insert($part);
                }
            }
        });
    }

    private function invoices(Centre $centre, int $i): void
    {
        for ($ago = 24; $ago >= 1; $ago--) {
            $month = now()->startOfMonth()->subMonthsNoOverflow($ago)->toDateString();
            Invoice::create(['number' => $i * 24 + 25 - $ago, 'for_centre_id' => $centre->id, 'month' => $month, 'day' => $month, 'due_day' => $month, 'total_cents' => 49_900, 'vat_cents' => 6_509, 'details' => ['from' => [], 'to' => [], 'lines' => [['title' => 'x', 'units' => 1, 'unit' => 'centre', 'price' => 49_900, 'amount' => 49_900]], 'vatRate' => 1500]]);
        }
    }

    /** A signed-in browser, so the load test measures pages and not the sign-in. */
    private function session(SessionManager $sessions, Encrypter $lock, Account $account, ?Centre $centre): string
    {
        /** @var Session $session */
        $session = $sessions->driver();
        $session->setId('');
        $session->start();
        $session->flush();
        $session->put(['login_web_'.sha1(SessionGuard::class) => $account->id, 'second_step_at' => now()->addHours(10)->getTimestamp(), 'strong' => true, 'centre_id' => $centre?->id, 'session_round' => $account->refresh()->session_round]);
        $session->save();
        $name = $session->getName();

        return $name.'='.urlencode($lock->encrypt(CookieValuePrefix::create($name, $lock->getKey()).$session->getId(), false));
    }
}
