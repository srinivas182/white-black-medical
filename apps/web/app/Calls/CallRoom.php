<?php

declare(strict_types=1);

namespace App\Calls;

use App\Centres\StaffMember;
use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Connections\SendFailed;
use App\Connections\Services\TestCalls;
use App\Country\Country;
use App\Diary\Visit;
use App\Files\SafePicture;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** What both sides of an online visit share: the chat, the photos and the way into the call. Always inside the centre. */
final readonly class CallRoom
{
    private const int LONGEST_SIDE = 1600;

    public function __construct(private RoomRules $rules, private Connections $connections, private Catalogue $catalogue, private StringEncrypter $lock, private CentreContext $context) {}

    public function find(Visit $visit): ?Call
    {
        return Call::query()->where('visit_id', $visit->id)->first();
    }

    /** One room for each visit, also when both sides come at the same moment. */
    public function of(Visit $visit): Call
    {
        Call::query()->insertOrIgnore(['id' => (string) str()->uuid7(), 'centre_id' => $this->context->requireCentreId(), 'visit_id' => $visit->id, 'created_at' => now(), 'updated_at' => now()]);

        return Call::query()->where('visit_id', $visit->id)->lockForUpdate()->sole();
    }

    /** Who is really there. That can be a colleague of the one who was booked. */
    public function host(Visit $visit, ?Call $call): string
    {
        return ($call?->admitted_by === null ? null : StaffMember::query()->find($call->admitted_by)?->name) ?? $visit->person->name;
    }

    public function canCall(): bool
    {
        return $this->connections->forCalls() !== null;
    }

    /** @param  ?StaffMember  $by  Null: the patient */
    public function say(Call $call, string $words, ?string $picture, string $key, ?StaffMember $by): void
    {
        // Tapped twice on a slow line: the first one counts.
        if (CallLine::query()->where('key', $key)->exists()) {
            return;
        }

        if ($call->agreed_at === null || $call->ended_at !== null || ! $this->rules->isOpen($call->visit)) {
            throw new Refusal('This visit is closed. Nobody would read it here. Please call the centre.');
        }

        if ($words === '' && $picture === null) {
            throw new Refusal('Write something or choose a photo.');
        }

        if ($call->lines()->count() >= $this->rules->number('mostLines')) {
            throw new Refusal('This chat is full. Please go on by voice or phone.');
        }

        if ($picture !== null && $call->lines()->whereNotNull('bytes')->count() >= $this->rules->number('mostPictures')) {
            throw new Refusal('There is room for '.$this->rules->number('mostPictures').' photos in one visit.');
        }

        $jpg = $picture === null ? null : SafePicture::open($picture, 100)->within(self::LONGEST_SIDE, self::LONGEST_SIDE)->jpg();
        $line = CallLine::create(['call_id' => $call->id, 'staff_member_id' => $by?->id, 'words' => $words === '' ? null : $words, 'bytes' => $jpg === null ? null : strlen($jpg), 'key' => $key]);
        // Last: when the disk fails, no line stays behind.
        $jpg === null || $this->disk()->put($line->path(), $this->lock->encryptString($jpg)) || throw new RuntimeException('The photo could not be stored.');
    }

    /** @return list<array<string, mixed>> */
    public function lines(?Call $call, bool $forStaff, Country $country): array
    {
        if ($call === null) {
            return [];
        }

        $lines = $call->lines()->get();
        $names = StaffMember::query()->whereKey($lines->pluck('staff_member_id')->filter()->unique()->all())->pluck('name', 'id');

        return array_values($lines->map(fn (CallLine $l): array => [
            'id' => $l->id, 'mine' => ($l->staff_member_id !== null) === $forStaff, 'by' => $l->staff_member_id === null ? 'Patient' : (string) ($names[$l->staff_member_id] ?? ''),
            'words' => $l->words, 'picture' => $l->bytes !== null, 'time' => $l->created_at->copy()->setTimezone($country->timezone)->format('H:i'),
        ])->all());
    }

    /** @return string The JPG */
    public function picture(Call $call, string $line): string
    {
        return $this->lock->decryptString((string) $this->disk()->get(CallLine::query()->where('call_id', $call->id)->whereNotNull('bytes')->findOrFail($line)->path()));
    }

    /**
     * Only while the doctor has opened the room. So nobody meets an empty line, and nobody comes back after the end.
     *
     * @return array{kind: string, url: string, token: string, key: string, side: string, video: bool}
     */
    public function ticket(Call $call, string $side): array
    {
        $service = $this->connections->forCalls() ?? throw new Refusal('There is no call service here. Use the chat or the phone.');

        if (! $call->isRunning()) {
            throw new Refusal('The doctor has not opened the room, or the visit is over.');
        }

        if ($call->want === 'chat') {
            throw new Refusal('The patient wants to write only.');
        }

        try {
            $ticket = $this->catalogue->calls($service->service)->ticket($service->keys, $this->room($call), $side);
        } catch (SendFailed $failed) {
            throw new Refusal($failed->getMessage());
        }

        // Kept as soon as somebody goes in. If it was only the phone in the end, the doctor says so.
        $call->used === null && $side !== 'interpreter' && $call->update(['used' => $call->want]);

        return [...$ticket, 'key' => base64_encode(hash_hmac('sha256', "call-key:{$call->id}", config()->string('app.key'), true)), 'side' => $side, 'video' => $call->want === 'video' && $side !== 'interpreter'];
    }

    /** Only this side goes out, the visit goes on. False: the service did not answer, so this person may still hear. */
    public function out(Call $call, string $side): bool
    {
        $service = $this->connections->forCalls();

        try {
            $service === null || $this->catalogue->calls($service->service)->out($service->keys, $this->room($call), $side);
        } catch (SendFailed $failed) {
            report($failed);

            return false;
        }

        return true;
    }

    public function dropped(Call $call): void
    {
        $call->isRunning() && $call->drops < 1000 && $call->increment('drops');
    }

    /** Everybody goes out. When the service does not answer, the tickets end by themselves. */
    public function close(Call $call): void
    {
        $service = $this->connections->forCalls();

        try {
            $service === null || $call->used === null || $this->catalogue->calls($service->service)->close($service->keys, $this->room($call));
        } catch (SendFailed $failed) {
            report($failed);
        }
    }

    /**
     * For the test service: the notes with which two browsers find each other.
     *
     * @param  ?array<string, mixed>  $note
     * @return array{at: int, notes: list<array<string, mixed>>}
     */
    public function pass(Call $call, string $side, ?array $note, int $after, TestCalls $test): array
    {
        abort_unless($this->connections->forCalls()?->service === 'test' && $call->isRunning(), 404);
        $note === null || $test->pass($this->room($call), $side, $note);

        return $test->after($this->room($call), $side, $after);
    }

    /** The service sees this number. It says nothing about the visit, also not to somebody who knows our numbers. */
    private function room(Call $call): string
    {
        return 'v'.substr(hash_hmac('sha256', "call-room:{$call->id}", config()->string('app.key')), 0, 40);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
