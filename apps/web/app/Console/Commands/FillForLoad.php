<?php

declare(strict_types=1);

namespace App\Console\Commands;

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
use App\Packages\Invoice;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Tenancy\CentreContext;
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

/**
 * Many made-up centres for the load test. Only for a database that ends in "_load", so it can never hit a real one.
 * Writes signed-in sessions for tools/load.mjs. See docs/testing/load.md.
 */
#[Signature('load:fill {centres=300 : How many} {--patients=200 : In each} {--big=30000 : Patients in the first one} {--out= : File for the sessions}')]
#[Description('Fill a load test database with made-up centres')]
final class FillForLoad extends Command
{
    private const array FIRST = ['Sipho', 'Lerato', 'Johan', 'Ayesha', 'Nomsa', 'Kagiso', 'Pieter', 'Zanele', 'Thabiso', 'Fatima', 'Anele', 'Busisiwe', 'Chris', 'Dineo', 'Elsa', 'Gugu', 'Hendrik'];

    private const array LAST = ['Khumalo', 'Botha', 'Patel', 'Dlamini', 'Molefe', 'Naidoo', 'Mbeki', 'Jacobs', 'Zulu', 'Nkosi', 'van Wyk', 'Mokoena', 'Sithole'];

    public function handle(OpenCentre $opener, CentreContext $context, PatientBook $book, SessionManager $sessions, Encrypter $lock): int
    {
        if (app()->isProduction() || ! str_ends_with((string) DB::connection()->getDatabaseName(), '_load')) {
            $this->components->error('Only for a database with a name that ends in "_load".');

            return self::FAILURE;
        }

        $hq = HqMember::query()->first() ?? HqMember::create(['account_id' => Account::forPhone(Phone::from('0820000001'))->id, 'name' => 'Load Test', 'role' => 'hq-super-admin']);
        $out = [];
        $before = Centre::query()->count();

        for ($i = $before; $i < $before + (int) $this->argument('centres'); $i++) {
            $phone = '06'.str_pad((string) $i, 8, '1', STR_PAD_LEFT);
            $centre = $opener->open("Load {$i}", 'centre', Phone::from($phone), 'Dr Load '.$i, $hq);
            $context->run($centre->id, function () use ($centre, $book, $i): void {
                $owner = StaffMember::query()->sole();
                $owner->update(['status' => 'active', 'roles' => ['centre-owner', 'doctor-and-solo-gp']]);
                $service = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'exempt']);
                $this->people($centre, $owner, $service, $book, $i === 0 ? (int) $this->option('big') : (int) $this->option('patients'));
            });
            $this->invoices($centre, $i);
            $account = Account::forPhone(Phone::from($phone));
            $out[] = ['centre' => $centre->id, 'cookie' => $this->session($sessions, $lock, $account, $centre), 'patient' => $context->run($centre->id, fn (): string => Patient::query()->firstOrFail()->id)];
            $i % 25 === 0 && $this->components->info("Centre {$i}");
        }

        $file = (string) $this->option('out');
        $file === '' || file_put_contents($file, json_encode($out, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function people(Centre $centre, StaffMember $owner, Service $service, PatientBook $book, int $many): void
    {
        $now = Carbon::now(Country::zone());
        $fixed = ['centre_id' => $centre->id, 'created_at' => now(), 'updated_at' => now()];
        [$number, $receipt] = [0, 0];

        for ($from = 0; $from < $many; $from += 500) {
            [$patients, $visits, $bills, $lines, $payments] = [[], [], [], [], []];

            for ($n = $from; $n < min($many, $from + 500); $n++) {
                $details = new PatientDetails(self::FIRST[$n % 17], self::LAST[intdiv($n, 17) % 13].($n > 221 ? ' '.chr(65 + $n % 26).chr(97 + intdiv($n, 26) % 26) : ''), $now->copy()->subDays(1_000 + $n * 7 % 28_000)->toDateString(), $n % 2 ? 'female' : 'male', 'none', null, '+277'.str_pad((string) $n, 8, '3', STR_PAD_LEFT), 'cash', null);
                $id = (string) str()->uuid7();
                $patients[] = [...(new Patient([...$book->columns($details), 'file_number' => $n + 1, 'registered_by' => $owner->id]))->getAttributes(), 'id' => $id, ...$fixed];

                // Three visits each, two of them paid. The newest fall on today.
                for ($v = 0; $v < 3; $v++) {
                    // Nobody can see two patients at once, not here either: 120 short visits a day, the newest first.
                    $slot = $n < 40 && $v === 0 ? $n : 120 + $n * 3 + $v;
                    $ago = intdiv($slot, 120);
                    $starts = $now->copy()->subDays($ago)->setTime(8, 0)->addMinutes($slot % 120 * 5);
                    $visits[] = ['id' => (string) str()->uuid7(), 'patient_id' => $id, 'staff_member_id' => $owner->id, 'service_id' => $service->id, 'starts_at' => $starts->copy()->utc(), 'ends_at' => $starts->copy()->addMinutes(5)->utc(), 'state' => $ago === 0 ? 'booked' : 'done', 'key' => (string) str()->uuid(), ...$fixed];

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

            foreach (['patients' => $patients, 'visits' => $visits, 'bills' => $bills, 'bill_lines' => array_map(fn (array $l): array => [...(new BillLine($l))->getAttributes(), 'centre_id' => $centre->id], $lines), 'payments' => $payments] as $table => $rows) {
                foreach (array_chunk($rows, 500) as $some) {
                    DB::table($table)->insert($some);
                }
            }
        }
    }

    private function invoices(Centre $centre, int $i): void
    {
        for ($ago = 24; $ago >= 1; $ago--) {
            $month = now()->startOfMonth()->subMonthsNoOverflow($ago)->toDateString();
            Invoice::create(['number' => $i * 24 + 25 - $ago, 'for_centre_id' => $centre->id, 'month' => $month, 'day' => $month, 'due_day' => $month, 'total_cents' => 49_900, 'vat_cents' => 6_509, 'details' => ['from' => [], 'to' => [], 'lines' => [['title' => 'x', 'units' => 1, 'unit' => 'centre', 'price' => 49_900, 'amount' => 49_900]], 'vatRate' => 1500]]);
        }
    }

    /** A signed-in browser, so the load test measures pages and not the sign-in. */
    private function session(SessionManager $sessions, Encrypter $lock, Account $account, Centre $centre): string
    {
        /** @var Session $session */
        $session = $sessions->driver();
        $session->setId('');
        $session->start();
        $session->flush();
        $session->put(['login_web_'.sha1(SessionGuard::class) => $account->id, 'second_step_at' => now()->addHours(10)->getTimestamp(), 'centre_id' => $centre->id, 'session_round' => $account->refresh()->session_round]);
        $session->save();
        $name = $session->getName();

        return $name.'='.urlencode($lock->encrypt(CookieValuePrefix::create($name, $lock->getKey()).$session->getId(), false));
    }
}
