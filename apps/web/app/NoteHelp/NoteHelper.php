<?php

declare(strict_types=1);

namespace App\NoteHelp;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Connections\DraftedNote;
use App\Connections\SendFailed;
use App\Imaging\ImageOrder;
use App\Imaging\PictureReport;
use App\Notes\Note;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Speech or short words become a draft. A person looks at each line, and only then it goes into the note. Signing stays with the person. */
final readonly class NoteHelper
{
    public const string UPDATE = 'ai-notes';

    /** A report has two parts, and nothing to think of: the computer must not lead the eye. */
    public const array PICTURE = ['found' => [], 'think' => []];

    public function __construct(private HelpRules $rules, private DraftCheck $check, private Connections $connections, private Catalogue $catalogue, private Updates $updates, private CentreContext $context, private StringEncrypter $lock, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** Which service, or null: then everybody types. */
    public function service(): ?string
    {
        return $this->connections->proven('notes')?->service;
    }

    public function start(Patient $patient, string $way, ?string $sound, ?string $words, int $seconds, string $yesBy, ?string $template, string $key, StaffMember $by, ?ImageOrder $image = null): NoteHelp
    {
        $known = NoteHelp::query()->where(['key' => $key, 'asked_by' => $by->id])->first();

        if ($known !== null) {
            return $known;
        }

        $patient->unchecked && throw new Refusal('First check who this is.');
        $service = $this->service() ?? throw new Refusal('No service is connected now. Please type the note.');
        // One at a time for one patient. An older try is thrown away.
        NoteHelp::query()->where(['patient_id' => $patient->id, 'asked_by' => $by->id, 'image_id' => $image?->id])->whereIn('state', ['waits', 'ready'])->get()->each(fn (NoteHelp $old) => $this->wipe($old, 'thrown'));
        $help = NoteHelp::create(['image_id' => $image?->id, 'patient_id' => $patient->id, 'asked_by' => $by->id, 'way' => $way, 'template' => $template, 'version' => $this->rules->rules['version'], 'yes_by' => $yesBy, 'state' => 'waits', 'service' => $service, 'seconds' => $seconds, 'words' => $words === null ? null : Unnamed::text($words, $patient), 'key' => $key]);
        $sound === null || $this->disk()->put($help->path(), $this->lock->encryptString($sound)) || throw new RuntimeException('The sound could not be stored.');
        $image !== null ? $this->log->centre($by, 'imaging.spoke', ['person' => $patient->name()], patientId: $patient->id) : $this->log->centre($by, 'note.help', ['person' => $patient->name(), 'yes' => $yesBy === 'carer' ? 'the carer' : 'the patient'], patientId: $patient->id);
        MakeDraft::dispatch($help->centre_id, $help->id);

        return $help;
    }

    /** Runs in the background. The service is asked outside the transaction, because it is slow. */
    public function make(string $centreId, string $helpId): void
    {
        $asked = $this->context->run($centreId, function () use ($helpId): ?array {
            $help = NoteHelp::query()->where('state', 'waits')->find($helpId);
            $connection = $this->connections->proven('notes');

            if ($help === null || $connection === null) {
                $help === null || $this->fail($help, 'No service is connected now.');

                return null;
            }

            $sound = $help->way === 'typed' ? null : $this->lock->decryptString((string) $this->disk()->get($help->path()));

            return [$connection->service, $connection->keys, $sound, $help->words, $help->image_id !== null ? self::PICTURE : ($this->rules->templates[$help->template ?? '']['prompts'] ?? [])];
        });

        if ($asked === null) {
            return;
        }

        [$service, $keys, $sound, $words, $prompts] = $asked;

        try {
            $answer = $this->catalogue->notes($service)->draft($keys, $sound, $words, $prompts);
        } catch (SendFailed $e) {
            $answer = $e->getMessage();
        }

        $this->context->run($centreId, function () use ($helpId, $answer): void {
            // Thrown away while the service was working: then nothing is kept.
            $help = NoteHelp::query()->lockForUpdate()->where('state', 'waits')->find($helpId);

            if ($help === null) {
                return;
            }

            if (! $answer instanceof DraftedNote || $answer->said === []) {
                $this->fail($help, is_string($answer) ? $answer : 'Nothing was understood.');

                return;
            }

            $draft = $this->check->look($answer);
            $this->disk()->delete($help->path());
            $help->update(['state' => 'ready', 'words' => null, 'draft' => $draft, 'took' => min(9999, (int) $help->created_at->diffInSeconds(now(), true)), 'lines' => count($draft['lines']), 'flagged' => count(array_filter($draft['lines'], fn (array $l): bool => $l['flags'] !== []))]);
        });
    }

    public function broke(string $centreId, string $helpId): void
    {
        $this->context->run($centreId, function () use ($helpId): void {
            $help = NoteHelp::query()->where('state', 'waits')->find($helpId);
            $help === null || $this->fail($help, 'The service did not answer.');
        });
    }

    public function mine(string $id, Patient $patient, StaffMember $me): NoteHelp
    {
        return NoteHelp::query()->where(['patient_id' => $patient->id, 'asked_by' => $me->id])->findOrFail($id);
    }

    public function open(Patient $patient, StaffMember $me, ?string $image = null): ?NoteHelp
    {
        return NoteHelp::query()->where(['patient_id' => $patient->id, 'asked_by' => $me->id, 'image_id' => $image])->whereIn('state', ['waits', 'ready', 'failed'])->where('created_at', '>', now()->subHours($this->rules->rules['keepHours']))->latest()->first();
    }

    /**
     * The person has looked at the lines and takes these.
     *
     * @param  list<int>  $chosen
     * @return array<string, string> Per part of the note
     */
    public function take(NoteHelp $help, array $chosen): array
    {
        $help->state === 'ready' && $help->draft !== null || throw new Refusal('This draft is not there any more. Please type the note.');
        $body = [];

        foreach ($help->draft['lines'] as $i => $line) {
            in_array($i, $chosen, true) && $body[$line['part']] = trim(($body[$line['part']] ?? '')."\n".$line['text']);
        }

        $body === [] && throw new Refusal('Tick at least one line, or throw the draft away.');
        $help->update(['taken' => $body, 'used_lines' => count(array_unique($chosen))]);

        return $body;
    }

    public function throwAway(NoteHelp $help): void
    {
        in_array($help->state, ['waits', 'ready', 'failed'], true) && $this->wipe($help, 'thrown');
    }

    /** The note is signed. Only now we know how good the draft was. */
    public function signed(string $id, Note $note, Patient $patient, StaffMember $by): void
    {
        $help = NoteHelp::query()->where(['patient_id' => $patient->id, 'asked_by' => $by->id, 'state' => 'ready', 'image_id' => null])->find($id);
        $help === null || $help->update(['changed' => $help->taken === null ? null : WordChange::percent(implode(' ', $help->taken), implode(' ', array_intersect_key($note->body, $help->taken))), 'note_id' => $note->id]);
        $help === null || $this->wipe($help, 'used');
    }

    /** The report about a picture is signed. */
    public function reported(string $id, ImageOrder $image, PictureReport $report, StaffMember $by): void
    {
        $help = NoteHelp::query()->where(['image_id' => $image->id, 'asked_by' => $by->id, 'state' => 'ready'])->find($id);
        $words = ['found' => $report->body['seen'], 'think' => $report->body['conclusion']];
        $help === null || $help->update(['changed' => $help->taken === null ? null : WordChange::percent(implode(' ', $help->taken), implode(' ', array_intersect_key($words, $help->taken)))]);
        $help === null || $this->wipe($help, 'used');
    }

    /** Was a draft of the computer put into this note? */
    public function wasTaken(?string $id, Patient $patient, StaffMember $by, ?string $image = null): bool
    {
        return $id !== null && NoteHelp::query()->where(['patient_id' => $patient->id, 'asked_by' => $by->id, 'state' => 'ready', 'image_id' => $image])->whereNotNull('taken')->whereKey($id)->exists();
    }

    /** Words that nobody signed do not stay. Runs inside the centre. */
    public function clean(): int
    {
        $old = NoteHelp::query()->whereIn('state', ['waits', 'ready', 'failed'])->where('created_at', '<', now()->subHours($this->rules->rules['keepHours']))->get();
        $old->each(fn (NoteHelp $h) => $this->wipe($h, 'thrown'));
        // A worker that died leaves a sound behind. It never lives longer than an hour.
        NoteHelp::query()->where('state', 'waits')->where('created_at', '<', now()->subHour())->get()->each(fn (NoteHelp $h) => $this->fail($h, 'The service did not answer.'));

        return $old->count();
    }

    private function fail(NoteHelp $help, string $why): void
    {
        $this->disk()->delete($help->path());
        $help->update(['state' => 'failed', 'words' => null, 'problem' => $why]);
    }

    private function wipe(NoteHelp $help, string $state): void
    {
        $this->disk()->delete($help->path());
        $help->update(['state' => $state, 'words' => null, 'draft' => null, 'taken' => null]);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
