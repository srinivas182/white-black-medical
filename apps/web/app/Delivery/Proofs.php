<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Files\SafePicture;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Photos of goods and machines. Drawn again, so the place inside the file is gone, and locked before they are kept. */
final readonly class Proofs
{
    private const int LONGEST_SIDE = 1600;

    public function __construct(private StringEncrypter $lock) {}

    public function draw(string $file): string
    {
        return SafePicture::open($file, 100)->within(self::LONGEST_SIDE, self::LONGEST_SIDE)->jpg();
    }

    public function keep(Delivery|SetupJob $of, string $jpg): void
    {
        $this->disk()->put(self::path($of), $this->lock->encryptString($jpg)) || throw new RuntimeException('The photo could not be stored.');
    }

    public function read(Delivery|SetupJob $of): ?string
    {
        $file = $of->photo ? $this->disk()->get(self::path($of)) : null;

        return $file === null ? null : $this->lock->decryptString($file);
    }

    public function forget(Delivery|SetupJob $of): void
    {
        $this->disk()->delete(self::path($of));
        $of->update(['photo' => false]);
    }

    /** Photos of work, loans and goods that go back. */
    public function keepAt(string $path, string $jpg): void
    {
        $this->disk()->put($path, $this->lock->encryptString($jpg)) || throw new RuntimeException('The photo could not be stored.');
    }

    public function forgetAt(string $path): void
    {
        $this->disk()->delete($path);
    }

    public function readAt(string $path): ?string
    {
        $file = $this->disk()->get($path);

        return $file === null ? null : $this->lock->decryptString($file);
    }

    private static function path(Delivery|SetupJob $of): string
    {
        return ($of instanceof Delivery ? 'deliveries' : 'machines')."/{$of->id}";
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
