<?php

declare(strict_types=1);

namespace App\Backup;

use RuntimeException;

/**
 * Locks a stream with a public key. The server that makes backups cannot open them again.
 * Each piece is signed and the last one is marked, so a changed or shortened file does not open.
 */
final class BackupLock
{
    private const string MARK = "BWMBACKUP1\n";

    private const int PIECE = 1_048_576;

    /** @return array{public: string, private: string} */
    public static function newKeys(): array
    {
        $pair = sodium_crypto_box_keypair();

        return ['public' => base64_encode(sodium_crypto_box_publickey($pair)), 'private' => base64_encode(sodium_crypto_box_secretkey($pair))];
    }

    /**
     * @param  resource  $from
     * @param  resource  $to
     */
    public static function lock($from, $to, string $publicKey): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        self::put($to, self::MARK.sodium_crypto_box_seal($key, self::key($publicKey, SODIUM_CRYPTO_BOX_PUBLICKEYBYTES)).$header);

        do {
            $piece = self::read($from, self::PIECE);
            $last = strlen($piece) < self::PIECE;
            $locked = sodium_crypto_secretstream_xchacha20poly1305_push($state, $piece, '', $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            self::put($to, pack('N', strlen($locked)).$locked);
        } while (! $last);
    }

    /**
     * @param  resource  $from
     * @param  resource  $to
     */
    public static function open($from, $to, string $privateKey): void
    {
        $private = self::key($privateKey, SODIUM_CRYPTO_BOX_SECRETKEYBYTES);

        if (self::read($from, strlen(self::MARK)) !== self::MARK) {
            throw new RuntimeException('This is not a backup of this platform.');
        }

        $key = sodium_crypto_box_seal_open(self::read($from, SODIUM_CRYPTO_BOX_SEALBYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES), sodium_crypto_box_keypair_from_secretkey_and_publickey($private, sodium_crypto_box_publickey_from_secretkey($private)));

        if ($key === false) {
            throw new RuntimeException('This key does not open the backup.');
        }

        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(self::read($from, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);

        do {
            $size = self::read($from, 4);
            $length = strlen($size) === 4 ? (int) (unpack('N', $size)[1] ?? 0) : 0;
            $piece = $length < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES || $length > self::PIECE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES ? false
                : sodium_crypto_secretstream_xchacha20poly1305_pull($state, self::read($from, $length));

            if (! is_array($piece)) {
                throw new RuntimeException('The backup is damaged or not complete.');
            }

            self::put($to, $piece[0]);
        } while ($piece[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
    }

    private static function key(string $text, int $bytes): string
    {
        $key = base64_decode(trim($text), true);

        return $key !== false && strlen($key) === $bytes ? $key : throw new RuntimeException('The key for backups is not right.');
    }

    /** @param  resource  $from */
    private static function read($from, int $bytes): string
    {
        $all = '';

        while (strlen($all) < $bytes && ! feof($from)) {
            $all .= fread($from, max(1, $bytes - strlen($all)));
        }

        return $all;
    }

    /** @param  resource  $to */
    private static function put($to, string $bytes): void
    {
        for ($at = 0; $at < strlen($bytes); $at += $done) {
            $done = fwrite($to, substr($bytes, $at));

            if ($done === false || $done === 0) {
                throw new RuntimeException('The backup could not be written.');
            }
        }
    }
}
