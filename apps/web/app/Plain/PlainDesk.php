<?php

declare(strict_types=1);

namespace App\Plain;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FollowUps\FollowDesk;
use App\Lab\LabBench;
use App\Lab\LabResult;
use App\Lab\LabResultLine;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use App\TestWords\TestWordDesk;
use App\Updates\Updates;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** What a doctor lets a patient see, and questions about it. The program never says what a value means. */
final readonly class PlainDesk
{
    public const string UPDATE = 'plain-results';

    public function __construct(private PlainRules $rules, private LabBench $bench, private Updates $updates, private Messenger $messenger, private Looks $looks, private ActivityLog $log, private StringEncrypter $lock, private FollowDesk $follow) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(LabBench::UPDATE, $centre);
    }

    /**
     * @param  array{head: string, next: string, next_on: ?string, lang: string, advice: string, told: bool, tell: bool}  $said
     * @param  ?array{sound: string, seconds: int}  $voice  Of the doctor
     * @return bool Did a message go out?
     */
    public function show(LabWork $work, array $said, ?array $voice, int $seen, Centre $centre, StaffMember $me): bool
    {
        $dated = $this->rules->nexts[$said['next']]['dated'];
        $today = Country::of($centre->country)->today()->toDateString();
        $dated && ($said['next_on'] === null || $said['next_on'] < $today) && throw ValidationException::withMessages(['next_on' => 'Choose a day from today on.']);
        $result = LabResult::query()->find($work->released_id);
        $said['head'] === 'well' && $result !== null && $this->isOdd($work, $result) && throw ValidationException::withMessages(['head' => 'A value is not as usual, and the patient sees that. Choose one of the other two.']);
        $kind = $voice === null ? null : ($this->kind($voice['sound']) ?? throw ValidationException::withMessages(['voice' => 'This is not a sound that we can play. Speak again.']));

        $letter = DB::transaction(function () use ($work, $said, $voice, $kind, $dated, $seen, $me): ResultLetter {
            $this->bench->show($work, $said['advice'], $said['told'], $seen, $me);
            // A question that waits goes along to the new one.
            $asked = ResultLetter::query()->where('work_id', $work->id)->whereNotNull('asked_at')->min('asked_at');
            $this->close($work);
            ResultLetter::query()->where('work_id', $work->id)->whereNotNull('asked_at')->update(['asked_at' => null]);
            $now = LabWork::query()->findOrFail($work->id);

            return ResultLetter::create([
                'work_id' => $now->id, 'result_id' => $now->shown_id, 'head' => $said['head'], 'next' => $said['next'], 'next_on' => $dated ? $said['next_on'] : null, 'lang' => $said['lang'], 'shown_by' => $me->id, 'asked_at' => $asked,
                ...($voice === null ? [] : ['voice_bytes' => strlen($voice['sound']), 'voice_kind' => $kind, 'voice_seconds' => $voice['seconds']]),
            ]);
        });

        $this->next($work, $letter, $centre, $me);

        if ($voice !== null && ! $this->disk()->put($letter->voicePath(), $this->lock->encryptString($voice['sound']))) {
            $letter->update(['voice_bytes' => null, 'voice_kind' => null, 'voice_seconds' => null]);

            throw new RuntimeException('The voice could not be stored.');
        }

        $this->log->centre($me, 'result.shown', ['person' => $this->bench->person($work)->name()], patientId: $work->patient_id);

        return $said['tell'] && $this->sees($work) && $this->tell($work, $centre);
    }

    /** What the patient reads as the next step stands on the list of the doctor too. */
    private function next(LabWork $work, ResultLetter $letter, Centre $centre, StaffMember $me): void
    {
        if (! $this->follow->on($centre) || ! in_array($letter->next, ['again', 'come', 'call'], true)) {
            return;
        }

        $what = $work->careful ? 'a test with rules of its own' : $work->test;
        $title = match ($letter->next) {
            'again' => "Test again: {$what}",
            'come' => "Comes back to talk about {$what}",
            default => "Call the patient about {$what}",
        };
        $this->follow->give($this->bench->person($work), $title, $me->id, $letter->next_on ?? Country::of($centre->country)->today()->toDateString(), $letter->id, $centre, $me, ['source' => 'result', 'work_id' => $work->id, 'letter_id' => $letter->id, ...($letter->next === 'again' ? ['test_id' => $work->test_id] : [])]);
    }

    public function hide(LabWork $work, StaffMember $me): void
    {
        DB::transaction(function () use ($work, $me): void {
            $this->bench->hide($work, $me);
            $this->close($work);
        });
    }

    /** @param  'app'|'phone'  $way */
    public function answer(LabWork $work, string $words, string $way, string $key, Centre $centre, StaffMember $me): void
    {
        $sent = DB::transaction(function () use ($work, $words, $way, $key, $me): bool {
            // Taken back or in doubt: then only a call is left.
            $letter = $this->letter($work) ?? ($way === 'phone' ? ResultLetter::query()->where('work_id', $work->id)->whereNotNull('asked_at')->lockForUpdate()->latest()->first() : null) ?? throw new Refusal('The patient does not see this result now. Please call.');

            if (ResultTalk::query()->where('key', $key)->exists()) {
                return false;
            }

            ResultTalk::create(['work_id' => $work->id, 'letter_id' => $letter->id, 'side' => 'centre', 'way' => $way, 'words' => $words, 'name' => $me->name, 'staff_id' => $me->id, 'key' => $key, 'waited' => $letter->asked_at === null ? null : (int) $letter->asked_at->diffInMinutes(now())]);
            $letter->update(['asked_at' => null, 'answered_at' => now()]);

            return true;
        });
        // After a call the patient knows it already.
        $sent && $way === 'app' && $this->tell($work, $centre);
    }

    /** The patient has not opened it, and somebody called. */
    public function called(LabWork $work, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($work, $words, $me): void {
            $letter = $this->letter($work) ?? throw new Refusal('The patient does not see this result now.');
            ($letter->opened_at !== null || $letter->called_at !== null) && throw new Refusal('This is settled already.');
            $letter->update(['called_at' => now()]);
            LabResultLine::create(['work_id' => $work->id, 'words' => "Not opened by the patient, so we called. {$words}", 'actor' => $me->name]);
        });
    }

    /** The doctor told it in the room or by phone, and it does not go into the app. */
    public function told(LabWork $work, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($work, $words, $me): void {
            $now = LabWork::query()->lockForUpdate()->findOrFail($work->id);
            ($now->released_id === null || $now->shown_id !== null || $now->told_at !== null) && throw new Refusal('This is settled already.');
            $now->update(['told_at' => now()]);
            LabResultLine::create(['work_id' => $now->id, 'words' => "The patient was told another way. {$words}", 'actor' => $me->name]);
        });
    }

    /** From the account of a patient. A key that is here already counts as done. */
    public function ask(LabWork $work, string $words, string $name, string $key, Centre $centre): void
    {
        $first = DB::transaction(function () use ($work, $words, $name, $key): ?ResultLetter {
            $letter = $this->letter($work) ?? throw new Refusal('This result is looked at again now. Please call the centre.');

            if (ResultTalk::query()->where('key', $key)->exists()) {
                return null;
            }

            $lines = ResultTalk::query()->where('work_id', $work->id)->orderByDesc('id')->limit($this->rules->mostLines)->pluck('side');
            $lines->count() >= $this->rules->mostLines && throw new Refusal('There is a lot to talk about. Please book a visit, or call.');
            $lines->takeWhile(fn (string $s): bool => $s === 'patient')->count() >= $this->rules->mostOpen && throw new Refusal('Your questions are with the doctor. Please wait for the answer, or call.');
            ResultTalk::create(['work_id' => $work->id, 'letter_id' => $letter->id, 'side' => 'patient', 'words' => $words, 'name' => $name, 'key' => $key]);
            $new = $letter->asked_at === null;
            $letter->update(['asked_at' => $letter->asked_at ?? now(), 'opened_at' => $letter->opened_at ?? now(), 'clear_at' => null]);

            return $new ? $letter : null;
        });

        if ($first === null) {
            return;
        }

        $doctor = StaffMember::query()->whereKey($first->shown_by)->where('status', 'active')->first();
        // Without one, it stands on the page of every doctor.
        $doctor === null || $doctor->phone === '' || ! $doctor->may(Ability::ShowResults) || $this->messenger->toStaff('result_asked', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.tests.result', $work->id)], $doctor->phone);
    }

    /** The one that counts now, and that the patient really sees. */
    public function letter(LabWork $work): ?ResultLetter
    {
        $now = LabWork::query()->findOrFail($work->id);

        return $now->shown_id === null || $now->shown_id !== $now->released_id || $now->state !== 'out' || $now->doubt ? null : ResultLetter::query()->where(['work_id' => $work->id, 'result_id' => $now->shown_id])->whereNull('gone_at')->lockForUpdate()->first();
    }

    public function voice(ResultLetter $letter): string
    {
        $locked = $letter->voice_kind === null ? null : $this->disk()->get($letter->voicePath());

        return $locked === null ? abort(404) : $this->lock->decryptString($locked);
    }

    /** Is there an account that may see what the centre writes about this person? */
    public function sees(LabWork $work): bool
    {
        return CareLink::query()->with('person')->where(['patient_id' => $this->bench->person($work)->id, 'sees_all' => true])->get()->contains(fn (CareLink $l): bool => $l->seesAll());
    }

    public function isOdd(LabWork $work, LabResult $result): bool
    {
        return $work->flag !== '' || $result->flag() !== '';
    }

    /**
     * What a test looks at. Any change has to be read by a doctor again.
     *
     * @param  array<string, string>  $parts
     */
    public function describe(LabTest $test, string $about, array $parts, StaffMember $me): PlainTest
    {
        $known = array_column($test->parts ?? [], 'key');
        $doctor = $me->may(Ability::ShowResults);
        // Whoever writes own words wants these to be seen, and not the ready ones.
        $row = PlainTest::query()->updateOrCreate(['test_id' => $test->id], ['about' => $about, 'parts' => array_filter(array_intersect_key($parts, array_flip($known)), fn (string $w): bool => $w !== ''), 'written_by' => $me->id, 'checked_by' => $doctor ? $me->id : null, 'checked_at' => $doctor ? now() : null, 'text_key' => null, 'part_keys' => null]);
        $this->log->centre($me, 'lab.setup', ['what' => $test->name]);

        return $row;
    }

    /**
     * Ready words from our list. A doctor of the centre says that they belong to this test. The own words stay, and count again when nothing is chosen.
     *
     * @param  ?string  $key  Null: the own words
     * @param  array<string, string>  $parts  Key of the value, key of the text
     */
    public function ready(LabTest $test, ?string $key, array $parts, StaffMember $me): void
    {
        $open = app(TestWordDesk::class)->open();
        $known = array_flip(array_column($test->parts ?? [], 'key'));
        $parts = array_filter(array_intersect_key($parts, $known), fn (string $k): bool => $k !== '');
        array_diff([...($key === null ? [] : [$key]), ...array_values($parts)], array_keys($open)) === [] || throw new Refusal('One of these texts is not ready any more. Look at the list again.');
        $row = PlainTest::query()->firstOrNew(['test_id' => $test->id], ['about' => '', 'parts' => [], 'written_by' => $me->id]);
        $row->fill(['text_key' => $key, 'part_keys' => $parts === [] ? null : $parts])->save();
        $this->log->centre($me, 'lab.setup', ['what' => $test->name]);
    }

    public function check(PlainTest $words, string $seen, StaffMember $me): void
    {
        $now = PlainTest::query()->lockForUpdate()->findOrFail($words->id);
        self::mark($now) === $seen || throw new Refusal('Somebody has changed these words. Read them again first.');
        $now->update(['checked_by' => $me->id, 'checked_at' => now()]);
        $this->log->centre($me, 'lab.setup', ['what' => (string) LabTest::query()->whereKey($now->test_id)->value('name')]);
    }

    /** Says if two people look at the same words. */
    public static function mark(PlainTest $words): string
    {
        $parts = $words->parts;
        ksort($parts);

        return substr(hash('sha256', json_encode([$words->about, $parts], JSON_THROW_ON_ERROR)), 0, 16);
    }

    /** Also when the old page lets a patient see it or takes it back: an old head must not stand beside new words. */
    public function close(LabWork $work): void
    {
        foreach (ResultLetter::query()->where('work_id', $work->id)->whereNull('gone_at')->get() as $old) {
            $old->update(['gone_at' => now()]);
            $this->follow->letterGone($old->id, 'The program');
        }
    }

    /** The words say nothing about a test, and the address does not either. */
    private function tell(LabWork $work, Centre $centre): bool
    {
        try {
            $this->messenger->toPatient('result_here', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me')], $this->bench->person($work));

            return true;
        } catch (Refusal) {
            // No phone number, or no messages wanted.
            return false;
        }
    }

    /** By the first bytes, not by what the browser says. */
    private function kind(string $sound): ?string
    {
        return match (true) {
            str_starts_with($sound, "\x1A\x45\xDF\xA3") => 'webm',
            str_starts_with($sound, 'OggS') => 'ogg',
            substr($sound, 4, 4) === 'ftyp' => 'mp4',
            default => null,
        };
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
