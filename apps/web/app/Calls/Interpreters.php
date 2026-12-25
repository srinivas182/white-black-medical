<?php

declare(strict_types=1);

namespace App\Calls;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Phone;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** A third person in the call, who translates. Asked by the care team, let in by the patient. */
final readonly class Interpreters
{
    public const string UPDATE = 'interpreter';

    /** The call service did not answer when somebody was sent out. */
    public const array STILL_THERE = ['kind' => 'failed', 'title' => 'The interpreter may still hear you', 'text' => 'The call service did not answer. Leave the call, wait half a minute, and start it again.'];

    public function __construct(private RoomRules $rules, private CallRoom $room, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private Updates $updates) {}

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', "interpreter:{$code}", config()->string('app.key'));
    }

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** @return ?array{name: string, language: string, kind: string, state: string} The one who counts now, for both sides. Null: nobody */
    public function shown(?Call $call): ?array
    {
        $now = $call === null ? null : $this->current($call);

        return $now === null ? null : ['name' => $now->details['name'], 'language' => $now->details['language'], 'kind' => $this->rules->title('interpreters', $now->kind), 'state' => match (true) {
            $now->agreed === null => 'asked', $now->agreed === false => 'no', $now->promised_at === null => 'coming', default => 'here',
        }];
    }

    /** @param  array{name: string, language: string, phone: string, kind: string}  $said */
    public function ask(Call $call, array $said, StaffMember $by): void
    {
        $call->agreed_at !== null && $call->ended_at === null || throw new Refusal('The patient is not in the waiting room yet, or the visit is over.');
        $call->want === 'chat' && throw new Refusal('The patient wants to write only. An interpreter needs the voice.');
        $now = $this->current($call);
        $now !== null && $now->agreed !== false && throw new Refusal("{$now->details['name']} is asked already. First end that.");
        $now?->update(['ended_at' => now()]);
        Interpreter::create(['call_id' => $call->id, 'details' => ['name' => $said['name'], 'language' => $said['language'], 'phone' => $said['phone']], 'kind' => $said['kind'], 'asked_by' => $by->id]);
        $this->log->centre($by, 'online.interpreter_asked', ['person' => $call->visit->patient->name(), 'name' => $said['name'], 'language' => $said['language']], patientId: $call->visit->patient_id);
    }

    /** Only now does the interpreter hear of it. */
    public function answer(Call $call, bool $yes, Centre $centre): void
    {
        $now = $this->current($call);

        if ($now === null || $now->agreed !== null) {
            return;
        }

        $now->update(['agreed' => $yes, 'answered_at' => now()]);
        $this->log->centre(null, $yes ? 'online.interpreter_yes' : 'online.interpreter_no', ['person' => $call->visit->patient->name(), 'name' => $now->details['name']], actor: 'The patient', patientId: $call->visit->patient_id);

        if (! $yes) {
            return;
        }

        $code = bin2hex(random_bytes(20));
        DB::table('interpreter_links')->insert(['fingerprint' => self::fingerprint($code), 'for_centre_id' => $centre->id, 'interpreter_id' => $now->id, 'ends_at' => now()->addHours(3)]);
        $this->messenger->toStaff('interpreter_asked', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('interpreter', $code)], (string) Phone::from($now->details['phone'], $centre->country));
    }

    public function promise(Call $call, string $id): void
    {
        $now = Interpreter::query()->where('call_id', $call->id)->findOrFail($id);
        $now->promised_at === null && $now->update(['promised_at' => now()]);
    }

    public function hasPromised(string $id): bool
    {
        return Interpreter::query()->whereKey($id)->whereNotNull('promised_at')->exists();
    }

    /** Both sides can do this at any time. False: the call service did not answer, so this person may still hear. */
    public function end(Call $call, ?StaffMember $by): bool
    {
        $now = $this->current($call);

        if ($now === null) {
            return true;
        }

        $now->update(['ended_at' => now()]);
        DB::table('interpreter_links')->where('interpreter_id', $now->id)->delete();
        $this->log->centre($by, 'online.interpreter_ended', ['person' => $call->visit->patient->name(), 'name' => $now->details['name']], actor: 'The patient', patientId: $call->visit->patient_id);

        return $now->promised_at === null || $this->room->out($call, 'interpreter');
    }

    private function current(Call $call): ?Interpreter
    {
        return Interpreter::query()->where('call_id', $call->id)->whereNull('ended_at')->latest()->orderByDesc('id')->first();
    }
}
