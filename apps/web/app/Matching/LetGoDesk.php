<?php

declare(strict_types=1);

namespace App\Matching;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\BillMaker;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\OwnPart\OwnMoney;
use App\Prices\Money;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** The centre does not ask for the rest any more. One person asks, another one says yes, and a credit note is written. */
final readonly class LetGoDesk
{
    public function __construct(private OwnMoney $money, private BillMaker $bills, private ActivityLog $log) {}

    public function ask(string $billId, string $why, StaffMember $me): LetGo
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["let-go:{$billId}"]);
        $bill = Bill::query()->with(['payments', 'creditNote'])->whereNull('corrects_id')->findOrFail($billId);
        $state = $this->money->shares(collect([$bill]))[$bill->id]['state'];
        $bill->open() > 0 || throw new Refusal('Nothing is open on this bill.');
        ! in_array($state, ['with', 'way', 'prepare', 'yes', 'no', 'back'], true) || throw new Refusal('The medical aid has not answered yet. Wait for it first.');
        $bill->creditNote === null || throw new Refusal('This bill is corrected already. Only one credit note fits to a bill.');
        ! LetGo::query()->where(['bill_id' => $bill->id, 'state' => 'asked'])->exists() || throw new Refusal('Somebody has asked for this already.');

        return LetGo::create(['bill_id' => $bill->id, 'cents' => $bill->open(), 'why' => $why, 'asked_by' => $me->id]);
    }

    public function say(string $id, bool $yes, Centre $centre, StaffMember $me): LetGo
    {
        $ask = LetGo::query()->lockForUpdate()->findOrFail($id);
        $ask->state === 'asked' || throw new Refusal('Somebody has answered already.');
        $alone = $ask->asked_by === $me->id;
        $alone && $yes && ! self::alone($me) && throw new Refusal('You asked for it yourself. Somebody else has to say yes.');
        $note = null;

        if ($yes) {
            $bill = Bill::query()->with(['payments', 'creditNote'])->findOrFail($ask->bill_id);
            $bill->open() === $ask->cents || throw new Refusal('Something else is open on this bill now. Say no, and look again.');
            $note = $this->bills->letGo($bill, $ask->cents, $ask->why, $centre, $me);
            $this->log->centre($me, 'bill.let_go', ['number' => (string) $bill->number, 'amount' => Money::text($ask->cents)], patientId: $bill->patient_id);
        }

        $ask->update(['state' => $yes ? 'yes' : 'no', 'said_by' => $me->id, 'said_at' => now(), 'alone' => $alone && $yes, 'note_id' => $note?->id]);

        return $ask;
    }

    /** Nobody else here may say yes, as in a practice of one doctor. */
    public static function alone(StaffMember $me): bool
    {
        return ! StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->contains(fn (StaffMember $m): bool => $m->may(Ability::CorrectBills));
    }
}
