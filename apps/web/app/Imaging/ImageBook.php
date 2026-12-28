<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Files\SafePicture;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** From "please make a picture" to the dose: the right person, the right part, and nobody goes in with an open question. */
final readonly class ImageBook
{
    public const string UPDATE = 'imaging';

    public function __construct(private ImageRules $rules, private ImageSetup $setup, private ActivityLog $log, private StringEncrypter $safe, private Updates $updates) {}

    /**
     * @param  array{exam: string, side: string, reason: string, urgent: bool, from: string, fromNumber: string, sure: bool, key: string}  $said
     * @return ImageOrder|list<string> Pictures from before that need a second look first
     */
    public function order(Patient $patient, array $said, Centre $centre, StaffMember $me): ImageOrder|array
    {
        $first = ImageOrder::query()->where('key', $said['key'])->first();

        if ($first !== null) {
            return $first;
        }

        $patient->unchecked && throw new Refusal('First check who this is. The picture carries this name.');
        $exam = ImageExam::query()->where('active', true)->find($said['exam']) ?? throw ValidationException::withMessages(['exam' => 'Choose what has to be pictured.']);
        $exam->sided && $said['side'] === '' && throw ValidationException::withMessages(['side' => 'Left or right? A picture of the wrong side is a picture too much.']);

        // Only a registered person may ask for a picture. Who types a letter from outside writes down who that is.
        if (! $me->may(Ability::OrderImages) || $said['from'] !== '') {
            mb_strlen($said['from']) < 3 && throw ValidationException::withMessages(['from' => 'Write the name of the doctor who asks for it.']);
            mb_strlen($said['fromNumber']) < 4 && throw ValidationException::withMessages(['fromNumber' => 'Write the practice number, or the number at the '.Country::here()->offices['council']['name'].', from the letter.']);
        }

        $before = $said['sure'] ? [] : $this->before($patient, $exam, Country::of($centre->country));

        if ($before !== []) {
            return $before;
        }

        return DB::transaction(function () use ($patient, $said, $exam, $centre, $me): ImageOrder {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["imaging:{$centre->id}"]);
            $order = ImageOrder::create([
                'number' => (int) ImageOrder::query()->max('number') + 1, 'patient_id' => $patient->id, 'exam_id' => $exam->id, 'kind' => $exam->kind, 'minutes' => $exam->minutes, 'side' => $exam->sided ? $said['side'] : '', 'urgent' => $said['urgent'], 'ordered_by' => $me->id, 'key' => $said['key'],
                'about' => ['exam' => $exam->name, 'reason' => $said['reason'], 'from' => $said['from'], 'fromNumber' => $said['fromNumber']],
            ]);
            $this->wrote($order, "Ordered, number {$order->number}".($said['urgent'] ? '. Urgent' : '').($said['from'] === '' ? '' : ". Asked by {$said['from']}, {$said['fromNumber']}"), $me);
            $this->log->centre($me, 'imaging.wrote', ['person' => $patient->name()], patientId: $patient->id);

            return $order;
        });
    }

    /** @return list<string> */
    private function before(Patient $patient, ImageExam $exam, Country $country): array
    {
        $old = ImageOrder::query()->whereIn('patient_id', CareBook::files($patient))->where('exam_id', $exam->id)->where(fn ($q) => $q->where('done_at', '>', now()->subDays($this->rules->repeatDays))->orWhereNotIn('state', ['done', 'off']))->latest()->limit(5)->get();

        return array_values($old->map(fn (ImageOrder $o): string => $o->state === 'done'
            ? "{$exam->name} was made on {$o->done_at?->copy()->setTimezone($country->timezone)->format('j M')} already. Is that picture enough?"
            : "{$exam->name} is ordered already, number {$o->number}. It is not made yet.")->all());
    }

    public function plan(ImageOrder $order, string $machine, Carbon $at, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $machine, $at, $me): void {
            $place = ImageMachine::query()->where('active', true)->lockForUpdate()->findOrFail($machine);
            $now = $this->lock($order, ['wait', 'plan']);
            $place->kind === $now->kind || throw new Refusal('This machine makes another kind of picture.');
            $at->lt(now()->subMinutes(15)) && throw ValidationException::withMessages(['at' => 'This time is over. Choose another one.']);
            $ends = $at->copy()->addMinutes($now->minutes);
            // The row of the machine is locked, so two people cannot take the same time.
            ImageOrder::query()->where('machine_id', $place->id)->whereKeyNot($now->id)->whereNot('state', 'off')->where('starts_at', '<', $ends)->where('ends_at', '>', $at)->exists() && throw ValidationException::withMessages(['at' => 'Somebody has this time already. Choose another one.']);
            $now->update(['state' => 'plan', 'machine_id' => $place->id, 'starts_at' => $at, 'ends_at' => $ends]);
            $this->wrote($now, "Planned for {$this->clock($at)}, {$place->name}", $me);
        });
    }

    public function arrived(ImageOrder $order, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $me): void {
            $now = $this->lock($order, ['plan']);
            $now->update(['state' => 'here']);
            $this->wrote($now, 'Is here', $me);
        });
    }

    /**
     * Who is it, and may this person go in? Asked on the day, by the person who works with the machine.
     *
     * @param  array{born: string, way: string, part: bool, answers: array<string, string>, words: string}  $said
     * @return 'ready'|'stop'|'wrong' Wrong: the birth date does not fit
     */
    public function check(ImageOrder $order, array $said, StaffMember $me): string
    {
        $this->setup->accepted() === null && throw new Refusal('A radiographer or radiologist of your centre has to read the questions first. They stand under Machines and pictures.');

        return DB::transaction(function () use ($order, $said, $me): string {
            $now = $this->lock($order, ['plan', 'here', 'stop', 'ready']);
            ImageSetup::mayUse($me, $now->kind) || throw new Refusal('Only a radiographer or a radiologist works with this machine.');
            $patient = $now->patient;

            if (! hash_equals($patient->birth_date, $said['born'])) {
                $this->wrote($now, 'The birth date did not fit. Nobody went in', $me);

                return 'wrong';
            }

            $asks = $this->questions($now);
            $missing = array_filter($asks, fn (array $q): bool => ! in_array($said['answers'][$q['key']] ?? '', ['yes', 'no', 'unknown'], true));
            $missing !== [] && throw ValidationException::withMessages(array_fill_keys(array_map(fn (array $q): string => "answers.{$q['key']}", $missing), 'Ask this too.'));
            $stops = array_values(array_filter($asks, fn (array $q): bool => $q['stops'] && $said['answers'][$q['key']] !== 'no'));
            // The words of the question are kept as they were read out, because the list can change later.
            $kept = array_map(fn (array $q): array => ['key' => $q['key'], 'ask' => $q['ask'], 'said' => $said['answers'][$q['key']], 'stops' => $q['stops'], 'todo' => $q['todo']], $asks);
            $now->update(['state' => $stops === [] ? 'ready' : 'stop', 'checked_by' => $me->id, 'checked_at' => now(), 'answers' => ['way' => $said['way'], 'words' => $said['words'], 'asks' => $kept], 'decision' => null]);
            $this->wrote($now, 'Asked: '.$this->rules->ways[$said['way']].', and which part'.($stops === [] ? '. Nothing speaks against it' : '. Stopped: '.implode(' ', array_column($stops, 'ask'))), $me);

            return $stops === [] ? 'ready' : 'stop';
        });
    }

    /** @return list<array{key: string, when: string, ask: string, stops: bool, todo: string}> */
    public function questions(ImageOrder $order): array
    {
        $exam = $order->exam;

        return $this->rules->asks($order->kind, $exam->womb, $order->patient->sex, (int) Carbon::parse($order->patient->birth_date)->diffInYears(now()), $exam->asks);
    }

    /**
     * After a stop. A doctor decides here, or on the phone: then the name of the doctor is written down.
     *
     * @param  array{go: bool, words: string, phone: string}  $said
     */
    public function decide(ImageOrder $order, array $said, StaffMember $me): void
    {
        $me->may(Ability::DecideImages) || $said['phone'] !== '' || throw ValidationException::withMessages(['phone' => 'Write the name of the doctor who decides.']);

        DB::transaction(function () use ($order, $said, $me): void {
            $now = $this->lock($order, ['stop']);
            $by = $said['phone'] !== '' ? $said['phone'] : $me->name;
            $now->update(['decision' => ['go' => $said['go'], 'words' => $said['words'], 'by' => $by, 'phone' => $said['phone'] !== '', 'at' => now()->toIso8601String()], ...($said['go'] ? ['state' => 'ready', 'checked_at' => now()] : ['state' => 'off', 'problem' => $said['words'], 'done_at' => null])]);
            $this->wrote($now, ($said['go'] ? 'Decided to go on' : 'Decided not to make it').": {$said['words']}. By {$by}".($said['phone'] !== '' ? ', by phone' : ''), $me);
        });
    }

    /**
     * @param  array{exposures: int, repeats: int, why: string, dose: array<string, float>, none: bool, held: string, holder: string, holderFits: bool, door: bool, note: string, sure: bool}  $said
     * @return list<string> What looks like a slip of the finger
     */
    public function finish(ImageOrder $order, array $said, StaffMember $me): array
    {
        $kind = $this->rules->kinds[$order->kind];
        ImageSetup::mayUse($me, $order->kind) || throw new Refusal('Only a radiographer or a radiologist works with this machine.');
        $said['repeats'] > 0 && ! isset($this->rules->repeats[$said['why']]) && throw ValidationException::withMessages(['why' => 'Choose why it was made again.']);
        $kind['radiation'] && $said['repeats'] >= $said['exposures'] && throw ValidationException::withMessages(['exposures' => 'Count all of them, also the ones that were made again.']);
        $kind['magnet'] && ! $said['door'] && throw ValidationException::withMessages(['door' => 'At the magnet everybody is asked twice. The second time is at the door.']);
        $dose = array_intersect_key($said['dose'], array_flip($kind['dose']));
        $kind['radiation'] && $dose === [] && ! $said['none'] && throw ValidationException::withMessages(['dose' => 'Type what the machine shows, or tick that it shows nothing.']);
        $order->kind === 'fluoro' && ! isset($dose['minutes']) && throw ValidationException::withMessages(['dose' => 'For moving pictures the register needs the minutes.']);

        if ($kind['radiation'] && $said['held'] !== 'nobody') {
            mb_strlen($said['holder']) < 2 && throw ValidationException::withMessages(['holder' => 'Write who held the patient.']);
            $said['holderFits'] || throw ValidationException::withMessages(['holderFits' => 'Nobody under 18 and nobody who is pregnant may hold a patient, and never without an apron.']);
        }

        return DB::transaction(function () use ($order, $said, $dose, $kind, $me): array {
            $now = $this->lock($order, ['ready']);
            $now->checked_at?->lt(now()->subMinutes($this->rules->checkMinutes)) && throw new Refusal("The questions were asked more than {$this->rules->checkMinutes} minutes ago. Ask them again.");
            $unit = $this->rules->units[$now->machine->dap_unit ?? 'mGy·cm²'] ?? 1;
            isset($dose['dap']) && $dose['dap'] = round($dose['dap'] * $unit, 3);
            $odd = $said['sure'] ? [] : $this->odd($now, $dose, $kind['main']);

            if ($odd !== []) {
                return $odd;
            }

            $now->update([
                'reading' => $this->updates->has(ImageReading::UPDATE, Centre::query()->whereKey($now->centre_id)->firstOrFail()) ? 'wait' : null,
                'state' => 'done', 'done_by' => $me->id, 'done_at' => now(), 'exposures' => $kind['radiation'] ? $said['exposures'] : null, 'repeats' => $said['repeats'], 'repeat_why' => $said['repeats'] > 0 ? $said['why'] : null, 'dose' => $dose === [] ? null : $dose,
                'done_words' => ['held' => $kind['radiation'] ? $said['held'] : 'nobody', 'holder' => $said['held'] === 'nobody' ? '' : $said['holder'], 'note' => $said['note']],
            ]);
            $this->wrote($now, 'Picture made'.($said['repeats'] > 0 ? ". {$said['repeats']} made again: {$this->rules->repeats[$said['why']]}" : ''), $me);
            $this->log->centre($me, 'imaging.made', ['person' => $now->patient->name()], patientId: $now->patient_id);

            return [];
        });
    }

    /**
     * Compared with the middle of our own pictures. It says nothing about the patient, only that a finger may have slipped.
     *
     * @param  array<string, float>  $dose
     * @return list<string>
     */
    private function odd(ImageOrder $order, array $dose, ?string $main): array
    {
        if ($main === null || ! isset($dose[$main])) {
            return [];
        }

        $all = $this->doses($order->exam_id, $main, 200);
        $middle = count($all) < $this->rules->middleOf ? null : ImageRules::middle($all);

        return $middle !== null && $middle > 0 && $dose[$main] > $this->rules->oddTimes * $middle ? ["The dose is more than {$this->rules->oddTimes} times the usual one here. Look at the machine again: the point, and the unit."] : [];
    }

    /** @return list<float> The newest ones of one kind of picture */
    public function doses(string $exam, string $what, int $most): array
    {
        return array_values(ImageOrder::query()->where(['exam_id' => $exam, 'state' => 'done'])->whereNotNull('dose')->latest('done_at')->limit($most)->get(['id', 'centre_id', 'dose'])
            ->map(fn (ImageOrder $o): ?float => isset($o->dose[$what]) ? (float) $o->dose[$what] : null)->filter(fn (?float $v): bool => $v !== null)->all());
    }

    public function off(ImageOrder $order, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $why, $me): void {
            $now = $this->lock($order, ['wait', 'plan', 'here', 'stop', 'ready']);
            $now->update(['state' => 'off', 'problem' => $why]);
            $this->wrote($now, "Not made. {$why}", $me);
        });
    }

    /**
     * @param  string  $bytes  A photo, or the file of a machine
     * @return list<string> What does not fit, and needs a second look first
     */
    public function addFile(ImageOrder $order, string $bytes, bool $sure, StaffMember $me): array
    {
        ImageSetup::mayUse($me, $order->kind) || throw new Refusal('Only a radiographer or a radiologist works with this machine.');
        $dicom = DicomFile::isOne($bytes) ? DicomFile::open($bytes) : null;
        $says = $dicom?->says() ?? [];
        $doubts = [];

        if ($dicom !== null) {
            $patient = $order->patient;
            $says['birth'] !== null && $says['birth'] !== $patient->birth_date && throw new Refusal('Stop. This file says another birth date. It belongs to somebody else, or the wrong name was chosen at the machine.');
            $says['birth'] === null && $doubts[] = 'The file does not say a birth date. Look twice that it belongs to this patient.';
            $says['name'] !== '' && ! self::sameName($says['name'], $patient->name()) && $doubts[] = "The file says the name \"{$says['name']}\".";
            in_array($order->side, ['left', 'right'], true) && $says['side'] !== '' && $says['side'] !== $order->side && $doubts[] = "The order says {$order->side}, the file says {$says['side']}.";
        }

        if ($doubts !== [] && ! $sure) {
            return $doubts;
        }

        $picture = $dicom === null ? SafePicture::open($bytes, 100)->within(2400, 2400)->jpg() : $dicom->picture();

        return DB::transaction(function () use ($order, $bytes, $dicom, $says, $picture, $doubts, $me): array {
            $now = $this->lock($order, ['ready', 'done']);
            ImageFile::query()->where('order_id', $now->id)->whereNull('hidden_at')->count() >= $this->rules->mostFiles && throw new Refusal("There is room for {$this->rules->mostFiles} files. A whole CT belongs into the picture archive.");
            $file = ImageFile::create(['order_id' => $now->id, 'kind' => $dicom === null ? 'photo' : 'dicom', 'bytes' => strlen($bytes), 'shown' => $picture !== null, 'about' => $says, 'added_by' => $me->id]);
            $this->wrote($now, ($dicom === null ? 'Picture added' : 'File of the machine added').($doubts === [] ? '' : '. Looked at twice: '.implode(' ', $doubts)), $me);
            // Last: when the disk fails, no line stays behind.
            $dicom === null || $this->disk()->put($file->path('whole'), $this->safe->encryptString($bytes)) || throw new RuntimeException('The file could not be stored.');
            $picture === null || $this->disk()->put($file->path('picture'), $this->safe->encryptString($picture)) || throw new RuntimeException('The picture could not be stored.');

            return [];
        });
    }

    /** Two of the words are enough: machines write names in another order, and in capital letters. */
    private static function sameName(string $file, string $ours): bool
    {
        $words = fn (string $s): array => array_unique(array_filter(explode(' ', (string) preg_replace('/[^a-z]+/', ' ', strtolower(str($s)->ascii()->toString())))));

        return count(array_intersect($words($file), $words($ours))) >= min(2, count($words($ours)));
    }

    /** A wrong one goes out of sight, with a reason. It is not deleted. */
    public function hide(ImageOrder $order, string $fileId, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $fileId, $why, $me): void {
            $file = ImageFile::query()->where('order_id', $order->id)->whereNull('hidden_at')->lockForUpdate()->findOrFail($fileId);
            $file->update(['hidden_at' => now()]);
            $this->wrote($order, "Picture put away. {$why}", $me);
        });
    }

    /** @param  'picture'|'whole'  $what */
    public function read(ImageOrder $order, string $fileId, string $what, StaffMember $me): string
    {
        $file = ImageFile::query()->where('order_id', $order->id)->whereNull('hidden_at')->findOrFail($fileId);
        abort_unless($what === 'whole' ? $file->kind === 'dicom' : $file->shown, 404);
        $this->log->centreOnce($me, 'imaging.read', ['person' => $order->patient->name()], $order->patient_id);

        return $this->safe->decryptString((string) $this->disk()->get($file->path($what)));
    }

    /** @param  list<string>  $states */
    private function lock(ImageOrder $order, array $states): ImageOrder
    {
        $now = ImageOrder::query()->with(['patient', 'exam', 'machine'])->lockForUpdate()->findOrFail($order->id);

        return in_array($now->state, $states, true) ? $now : throw new Refusal('Somebody was faster. Look again at the page.');
    }

    private function wrote(ImageOrder $order, string $words, StaffMember $me): void
    {
        ImageLine::create(['order_id' => $order->id, 'words' => $words, 'actor' => $me->name]);
    }

    private function clock(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->format('j M, H:i');
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
