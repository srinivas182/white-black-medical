<?php

declare(strict_types=1);

namespace App\Checks;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Files\SafePicture;
use App\Quality\TaskDesk;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Photos of places and things, never of people. Whoever takes one says so, it is drawn again without place and time,
 * locked, and a second person can take it away when somebody is on it after all.
 */
final readonly class Marks
{
    public const string UPDATE = 'checks';

    private const int LONGEST_SIDE = 1600;

    public function __construct(private StringEncrypter $lock, private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(TaskDesk::UPDATE, $centre);
    }

    /** Before anything is written: a broken picture stops the whole step. */
    public function draw(string $file): string
    {
        return SafePicture::open($file, 100)->within(self::LONGEST_SIDE, self::LONGEST_SIDE)->jpg();
    }

    /** @param  array{round_id?: string, task_id?: string, line?: string}  $of */
    public function keep(array $of, string $words, ?string $jpg, StaffMember $me): void
    {
        if ($words === '' && $jpg === null) {
            return;
        }

        $mark = Mark::create([...$of, 'words' => $words === '' ? null : $words, 'photo' => $jpg !== null, 'by_id' => $me->id]);
        // Last: when the disk fails, no line stays behind.
        $jpg === null || $this->disk()->put(self::path($mark), $this->lock->encryptString($jpg)) || throw new RuntimeException('The photo could not be stored.');
    }

    public function read(Mark $mark): ?string
    {
        $file = $mark->photo && $mark->gone_at === null ? $this->disk()->get(self::path($mark)) : null;

        return $file === null ? null : $this->lock->decryptString($file);
    }

    /** The picture is erased. That there was one, who took it away and why, stays. */
    public function away(string $id, string $why, StaffMember $me): void
    {
        $mark = DB::transaction(function () use ($id, $why, $me): Mark {
            $mark = Mark::query()->where('photo', true)->lockForUpdate()->findOrFail($id);
            $mark->gone_at === null || throw new Refusal('This photo is gone already.');
            $mark->update(['gone_at' => now(), 'gone_by' => $me->id, 'gone_why' => $why]);

            return $mark;
        });
        $this->disk()->delete(self::path($mark));
    }

    private static function path(Mark $mark): string
    {
        return "centres/{$mark->getAttribute('centre_id')}/checks/{$mark->id}.jpg";
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
