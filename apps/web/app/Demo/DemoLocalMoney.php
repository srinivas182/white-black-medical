<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\BillSettings;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\LocalMoney\CentreWay;
use App\LocalMoney\CountryWay;
use App\LocalMoney\LocalMoney;
use App\LocalMoney\LocalPayment;
use App\LocalMoney\WayDay;
use App\Patients\Patient;
use App\Prices\Service;
use App\Prices\VatSettings;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** A made-up way to pay, made-up payments, and a tax that no law has written. */
final readonly class DemoLocalMoney
{
    private const string TITLE = 'Demo Pay (made up)';

    public function __construct(private Updates $updates) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => LocalMoney::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $way = CountryWay::query()->where(['country' => $country->code, 'title' => self::TITLE])->whereNull('off_at')->first() ?? $this->way($country);
        $today = $country->today();
        VatSettings::current()->registered || VatSettings::current()->fill(['registered' => true, 'number' => $country->test ? 'TAX-123456' : '4000000000'])->save();
        BillSettings::current()->address === null && BillSettings::current()->fill(['address' => '12 Demo Street'])->save();
        CentreWay::create(['way_id' => $way->id, 'body' => ['number' => '55 501', 'name' => $centre->name], 'state' => 'agreed', 'asked_by' => $owner->id, 'starts_at' => now()->subDays(20)]);

        $people = Patient::query()->where('unchecked', false)->orderBy('file_number')->limit(6)->get()->values();
        $service = Service::query()->where(['offered' => true, 'kind' => 'visit'])->orderBy('name')->first();

        if ($people->isEmpty() || $service === null) {
            return;
        }

        $number = (int) Bill::query()->max('number') + 700;
        $receipt = (int) Payment::query()->max('number');

        for ($ago = 12; $ago > 0; $ago--) {
            $day = $today->copy()->subDays($ago)->toDateString();
            $sum = 0;

            for ($i = 0; $i < 1 + $ago % 4; $i++) {
                $patient = $people[($ago + $i) % $people->count()];
                $cents = 25_000 + 4_000 * (($ago * 3 + $i) % 7);
                $sum += $cents;
                $bill = Bill::create(['number' => ++$number, 'patient_id' => $patient->id, 'staff_member_id' => $owner->id, 'payer' => 'cash', 'day' => $day, 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0, 'key' => (string) str()->uuid(), 'made_by' => $owner->id,
                    'details' => ['centre' => $centre->name, 'address' => null, 'vatNumber' => null, 'bank' => null, 'patient' => $patient->name(), 'file' => $patient->file_number, 'billTo' => '', 'doctor' => $owner->name, 'medicalAid' => null, 'discountReason' => '', 'madeBy' => $owner->name]]);
                BillLine::create(['bill_id' => $bill->id, 'service_id' => $service->id, 'name' => $service->name, 'quantity' => 1, 'price_cents' => $cents, 'discount_cents' => 0, 'amount_cents' => $cents, 'vat_kind' => 'exempt', 'vat_rate' => 0, 'vat_cents' => 0]);
                $payment = Payment::create(['bill_id' => $bill->id, 'number' => ++$receipt, 'way' => PayWay::BankTransfer, 'amount_cents' => $cents, 'day' => $day, 'key' => (string) str()->uuid(), 'received_by' => $owner->id]);
                LocalPayment::create(['payment_id' => $payment->id, 'way_id' => $way->id, 'title' => $way->title, 'code' => "DEMO{$number}", 'code_mark' => hash('sha256', "demo:{$centre->id}:{$number}")]);
            }

            // Yesterday waits, and three days ago one was missing.
            $ago > 1 && WayDay::create(['way_id' => $way->id, 'day' => $day, 'there_cents' => $ago === 3 ? $sum - 25_000 : $sum, 'words' => $ago === 3 ? 'One code is not on the list. We ask the patient' : null, 'made_by' => $owner->id]);
        }
    }

    private function way(Country $country): CountryWay
    {
        [$writer, $reader] = array_map(fn (string $n): HqMember => HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from($country->test ? Phone::demo($n) : "080000{$n}"))->id], ['name' => $n === '9998' ? 'Made-up Writer' : 'Made-up Reader', 'role' => 'hq-country-manager']), ['9998', '9997']);
        $day = $country->today()->addDays(60)->toDateString();
        DB::table('tax_changes')->where('country', $country->code)->whereNull('off_at')->exists() || DB::table('tax_changes')->insert(['id' => (string) str()->uuid(), 'country' => $country->code, 'from_day' => $day, 'basis_points' => $country->vatRateOn($day) + 100, 'source' => 'Made up for tests. No law says this', 'made_by' => $writer->id, 'by' => $writer->name, 'created_at' => now(), 'checked_id' => $reader->id, 'checked_by' => $reader->name, 'checked_at' => now()]);

        return CountryWay::create(['country' => $country->code, 'title' => self::TITLE, 'number_name' => 'Shop number', 'number_hint' => '12 345', 'code_name' => 'Code of the message', 'source' => 'Made up for tests. This service does not exist', 'made_by' => $writer->id, 'by' => $writer->name, 'checked_id' => $reader->id, 'checked_by' => $reader->name, 'expert' => 'Made-up Person', 'expert_is' => 'shop owner who does not exist', 'read_on' => $country->today()->toDateString(), 'checked_at' => now()]);
    }
}
