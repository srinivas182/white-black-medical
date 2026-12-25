<?php

declare(strict_types=1);

use App\Backup\BackupLock;

function streamOf(string $bytes)
{
    $s = fopen('php://temp', 'r+');
    fwrite($s, $bytes);
    rewind($s);

    return $s;
}
function lockedBytes(string $bytes, string $key): string
{
    BackupLock::lock(streamOf($bytes), $to = streamOf(''), $key);
    rewind($to);

    return (string) stream_get_contents($to);
}
function openedBytes(string $locked, string $key): string
{
    BackupLock::open(streamOf($locked), $to = streamOf(''), $key);
    rewind($to);

    return (string) stream_get_contents($to);
}

it('opens only with the private key, for every size', function (int $size): void {
    $keys = BackupLock::newKeys();
    $bytes = $size === 0 ? '' : random_bytes($size);
    $locked = lockedBytes($bytes, $keys['public']);
    expect(openedBytes($locked, $keys['private']) === $bytes)->toBeTrue();
    expect(fn () => openedBytes($locked, BackupLock::newKeys()['private']))->toThrow(RuntimeException::class, 'This key does not open the backup.')
        ->and(fn () => openedBytes($locked, $keys['public']))->toThrow(RuntimeException::class);
})->with([0, 1, 1_048_575, 1_048_576, 1_048_577, 3_000_000]);

it('refuses a file that was changed or cut', function (): void {
    $keys = BackupLock::newKeys();
    $locked = lockedBytes(random_bytes(2_500_000), $keys['public']);
    $changed = $locked;
    $changed[1_500_000] = $changed[1_500_000] === 'a' ? 'b' : 'a';
    foreach ([$changed, substr($locked, 0, -1), substr($locked, 0, 1_200_000), 'hello'] as $bad) {
        expect(fn () => openedBytes($bad, $keys['private']))->toThrow(RuntimeException::class);
    }
});
