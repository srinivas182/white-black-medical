<?php

declare(strict_types=1);

namespace App\Passport;

use App\Files\SafePicture;
use App\Identity\Account;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Photos of papers. Drawn again, locked, on a private disk. Only the account itself gets them back. */
final readonly class Papers
{
    public const int MOST = 60;

    /** Enough to read a page of small print. */
    private const int LONGEST_SIDE = 2000;

    public function __construct(private AccountEvents $events, private StringEncrypter $lock) {}

    public function add(Account $account, string $personId, string $kind, string $title, string $day, string $file): Paper
    {
        if (str_starts_with($file, '%PDF')) {
            throw new Refusal('We cannot take PDF files yet. Open it and take a picture of the page.');
        }

        $picture = SafePicture::open($file, 200)->within(self::LONGEST_SIDE, self::LONGEST_SIDE)->jpg();

        return DB::transaction(function () use ($account, $personId, $kind, $title, $day, $picture): Paper {
            $person = $account->people()->lockForUpdate()->findOrFail($personId);

            if (Paper::query()->where('person_id', $person->id)->count() >= self::MOST) {
                throw new Refusal('There is room for '.self::MOST.' papers. Delete an old one first.');
            }

            $paper = Paper::create(['person_id' => $person->id, 'kind' => $kind, 'title' => $title, 'day' => $day, 'bytes' => strlen($picture)]);
            $this->events->add($account, 'paper_added', ['person' => $person->first_name]);
            // Last: when the disk fails, no line stays behind.
            $this->disk()->put($paper->path(), $this->lock->encryptString($picture)) || throw new RuntimeException('The paper could not be stored.');

            return $paper;
        });
    }

    /** @return string The JPG */
    public function picture(Account $account, string $id): string
    {
        return $this->read($this->mine($account, $id));
    }

    public function read(Paper $paper): string
    {
        return $this->lock->decryptString((string) $this->disk()->get($paper->path()));
    }

    public function remove(Account $account, string $id): void
    {
        $paper = $this->mine($account, $id);
        // First the picture: a line without a picture can be deleted again, a picture without a line is never found.
        $this->disk()->delete($paper->path());
        $paper->delete();
        $this->events->add($account, 'paper_deleted');
    }

    /** The account is being erased. First the pictures, for the same reason as above. */
    public function eraseAll(Account $account): void
    {
        Paper::query()->whereIn('person_id', $account->people()->select('id'))->get()->each(fn (Paper $p): bool => $this->disk()->delete($p->path()));
    }

    private function mine(Account $account, string $id): Paper
    {
        return Paper::query()->whereIn('person_id', $account->people()->select('id'))->findOrFail($id);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
