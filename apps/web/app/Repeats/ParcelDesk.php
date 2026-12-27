<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Delivery\DoorCode;
use App\Look\Looks;
use App\Refusal;
use App\Scripts\Giving;
use App\Scripts\Prescription;
use App\Scripts\ScriptCode;
use App\Scripts\ScriptDesk;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Ready, on the way, handed over, or back. A pharmacist decides each step, and the medicine counts as given
 * only when the right person has it. What is on the way can always be finished, also when the update was taken back.
 *
 * @phpstan-import-type Who from Parcel
 */
final readonly class ParcelDesk
{
    public function __construct(private RepeatRules $rules, private AskDesk $asks, private Giving $giving, private ActivityLog $log, private ScriptDesk $scripts, private Looks $looks, private ScriptCode $codes) {}

    /**
     * @param  array<int, int>  $amounts  How many of which line
     * @param  Who  $who
     */
    public function ready(string $scriptId, array $amounts, array $who, bool $cold, string $key, Centre $centre): void
    {
        $this->asks->on($centre) || throw new Refusal('This centre does not have this now. Write down only what you give.');
        $made = DB::transaction(function () use ($scriptId, $amounts, $who, $cold, $key, $centre): ?Parcel {
            $script = Prescription::query()->with('patient')->lockForUpdate()->findOrFail($scriptId);

            if (Parcel::query()->where('key', $key)->exists()) {
                return null;
            }

            $script->signed === 'practice' && throw new Refusal('This was written for training. Give nothing.');
            Parcel::query()->where('prescription_id', $script->id)->whereIn('state', Parcel::OPEN)->exists() && throw new Refusal('Something of this prescription is ready already. Finish that first.');
            $items = [];
            $due = [];
            $today = Country::of($centre->country)->today()->toDateString();

            foreach (array_filter($amounts) as $line => $amount) {
                $look = $this->giving->look($scriptId, $line, $centre);
                $amount > $look['most'] && throw ValidationException::withMessages(["amounts.{$line}" => "At most {$look['most']} {$look['item']['unit']} at one time."]);
                Giving::early($look['due'], $today, $who['note']);
                $items[] = ['line' => $line, 'amount' => $amount];
                $look['due'] === null || $due[] = $look['due'];
            }

            $items === [] && throw ValidationException::withMessages(['amounts' => 'Type how many you have made ready.']);
            $first = $due === [] ? null : min($due);
            $parcel = Parcel::create(['patient_id' => $script->patient_id, 'prescription_id' => $script->id, 'items' => $items, 'who' => $who, 'cold' => $cold, 'day' => $today, 'due_on' => $first, 'in_time' => $first === null ? null : $today <= $first, 'code' => DoorCode::make(), 'key' => $key]);
            $this->line($parcel, 'Made ready', $who['pharmacist']);
            $this->write($parcel, 'parcel.ready', $script);

            return $parcel;
        });
        $made === null || $this->tell($made->id, 'parcel_ready', $centre, ['name' => $who['pharmacy'], 'code' => $made->code]);
    }

    /**
     * @param  array{name: string, kind: string}  $bringer
     */
    public function send(string $id, array $bringer, bool $coldBox, Centre $centre): void
    {
        $code = DB::transaction(function () use ($id, $bringer, $coldBox, $centre): string {
            [$parcel, $script] = $this->hold($id);
            $parcel->state === 'ready' || throw new Refusal('This is on the way already.');
            $items = array_intersect_key($script->read()['items'], array_flip(array_column($parcel->items, 'line')));
            $script->stopped_at === null || throw new Refusal('The doctor has stopped this prescription. Do not send it.');
            // Our own careful choice. The rules of the Pharmacy Council that we read do not speak of it.
            in_array('6', array_column($items, 'schedule'), true) && throw new Refusal('A Schedule 6 medicine is handed over only at the counter.');
            // Good Pharmacy Practice, 1.9.7(e): not for something that is needed at once and not repeated.
            $bringer['kind'] === 'courier' && in_array(1, array_column($items, 'times'), true) && throw new Refusal('A courier company may only bring medicine that is repeated. Let somebody of the pharmacy bring it, or let the patient collect it.');
            // Good Pharmacy Practice, 1.9.7(f).
            $parcel->cold && ! $coldBox && throw ValidationException::withMessages(['cold' => 'It has to stay cold. Pack it so, and tick this.']);
            $parcel->update(['state' => 'sent', 'way' => 'home', 'bringer' => $bringer, 'carry' => $this->codes->fresh(), 'sent_at' => now(), 'code_tries' => 0]);
            DB::table('script_parcel_links')->insert(['fingerprint' => self::fingerprint((string) $parcel->carry), 'for_centre_id' => $centre->id, 'parcel_id' => $parcel->id, 'ends_at' => now()->addDays($this->rules->number('carryDays'))]);
            $this->line($parcel, "On the way with {$bringer['name']}", $parcel->who['pharmacist']);
            $this->write($parcel, 'parcel.sent', $script);

            return $parcel->code;
        });
        $this->tell($id, 'parcel_sent', $centre, ['name' => $bringer['name'], 'code' => $code]);
    }

    /** Runs in a centre of its own before the rest, so a wrong try stays written. */
    public function isRight(string $id, string $typed): bool
    {
        return DB::transaction(function () use ($id, $typed): bool {
            [$parcel] = $this->hold($id);

            if ($parcel->code_tries < $this->rules->number('codeTries') && hash_equals($parcel->code, $typed)) {
                return true;
            }

            $parcel->update(['code_tries' => $parcel->code_tries + 1]);

            return false;
        });
    }

    public function wrongWords(string $id): string
    {
        return Parcel::query()->findOrFail($id)->code_tries >= $this->rules->number('codeTries') ? 'Too many wrong tries. Now only the pharmacy can hand it over, at the counter, after looking at the ID.' : 'This is not the code. The patient finds it in the message, or under My prescriptions.';
    }

    /**
     * @param  bool  $named  Somebody whom the patient has named, and not the patient
     * @param  string  $noCode  Why without the code. Only a pharmacist may, and only at the counter
     */
    public function hand(string $id, bool $named, string $noCode, string $by, Centre $centre): void
    {
        DB::transaction(function () use ($id, $named, $noCode, $by, $centre): void {
            [$parcel, $script] = $this->hold($id);
            $parcel->state === 'miss' && throw new Refusal('This is on its way back to the pharmacy.');
            $noCode !== '' && $parcel->state !== 'ready' && throw new Refusal('Without the code only at the counter.');
            $named && $parcel->receiver === null && throw new Refusal('The patient has named nobody. Give it only to the patient.');
            $taker = $named ? (string) $parcel->receiver : 'The patient';

            foreach ($parcel->items as $i) {
                $this->giving->give($script->id, $i['line'], $i['amount'], ['pharmacy' => $parcel->who['pharmacy'], 'pharmacist' => $parcel->who['pharmacist'], 'registration' => $parcel->who['registration'], 'note' => $parcel->who['note']], Uuid::uuid5($parcel->id, (string) $i['line'])->toString(), $centre, parcel: $parcel);
            }

            $parcel->update(['state' => 'done', 'taker' => $taker, 'no_code' => $noCode === '' ? null : $noCode, 'ended_at' => now()]);
            $this->line($parcel, ($named ? "Handed to {$taker}" : 'Handed to the patient').($noCode === '' ? ', with the code' : ", without the code: {$noCode}"), $by);
            $this->write($parcel, 'parcel.done', $script);
        });
        $number = (string) Parcel::query()->with('script')->findOrFail($id)->script->number;
        $this->tell($id, 'script_given', $centre, ['number' => $number]);
    }

    /** At the door it did not work. It goes back, and nothing counts as given. */
    public function miss(string $id, string $why, Centre $centre): void
    {
        DB::transaction(function () use ($id, $why): void {
            [$parcel, $script] = $this->hold($id);
            $parcel->state === 'sent' || throw new Refusal('This is not on the way any more.');
            $parcel->update(['state' => 'miss', 'why' => $this->rules->misses[$why]]);
            $this->line($parcel, "Not handed over: {$this->rules->misses[$why]}", $parcel->bringer['name'] ?? '');
            $this->write($parcel, 'parcel.missed', $script);
        });
        $this->tell($id, 'parcel_missed', $centre, ['link' => route('me.scripts')]);
    }

    /** The pharmacy has it again, or nobody came. Another pharmacy can give it now. */
    public function back(string $id, string $why, string $by): void
    {
        DB::transaction(function () use ($id, $why, $by): void {
            [$parcel, $script] = $this->hold($id);
            $parcel->update(['state' => 'back', 'why' => $parcel->state === 'miss' ? $parcel->why : $why, 'ended_at' => now()]);
            DB::table('script_parcel_links')->where('parcel_id', $parcel->id)->delete();
            $this->line($parcel, "Back at the pharmacy. {$why}", $by);
            $this->write($parcel, 'parcel.back', $script);
        });
    }

    /** Whom the patient has named, with a written yes. Empty: nobody else. */
    public function receiver(string $id, string $name, string $by): void
    {
        DB::transaction(function () use ($id, $name, $by): void {
            [$parcel] = $this->hold($id);
            $parcel->update(['receiver' => $name === '' ? null : $name]);
            $this->line($parcel, $name === '' ? 'Only the patient may take it' : "{$name} may take it too", $by);
        });
    }

    /** @return ?array{centre: string, parcel: string} */
    public static function find(string $typed): ?array
    {
        $found = DB::table('script_parcel_links')->where('fingerprint', self::fingerprint($typed))->where('ends_at', '>', now())->first();

        return $found === null ? null : ['centre' => (string) $found->for_centre_id, 'parcel' => (string) $found->parcel_id];
    }

    private static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', 'drop:'.ScriptCode::plain($code), config()->string('app.key'));
    }

    /**
     * First the prescription, then the parcel, always in this order: nobody waits for each other.
     *
     * @return array{Parcel, Prescription}
     */
    private function hold(string $id): array
    {
        $script = Prescription::query()->with(['patient', 'given'])->lockForUpdate()->findOrFail(Parcel::query()->findOrFail($id)->prescription_id);
        $parcel = Parcel::query()->lockForUpdate()->findOrFail($id);
        in_array($parcel->state, Parcel::OPEN, true) || throw new Refusal('This is finished already.');

        return [$parcel, $script];
    }

    private function line(Parcel $parcel, string $words, string $actor): void
    {
        ParcelLine::create(['parcel_id' => $parcel->id, 'words' => $words, 'actor' => $actor]);
    }

    private function write(Parcel $parcel, string $action, Prescription $script): void
    {
        $this->log->centre(null, $action, ['number' => (string) $script->number], actor: "Pharmacy: {$parcel->who['pharmacy']}", patientId: $parcel->patient_id);
    }

    /** @param  array<string, string>  $values */
    private function tell(string $id, string $text, Centre $centre, array $values): void
    {
        $this->scripts->tell(Parcel::query()->with('patient')->findOrFail($id)->patient, $text, ['centre' => $this->looks->of($centre)->name(), ...$values]);
    }
}
