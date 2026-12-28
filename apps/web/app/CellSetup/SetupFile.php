<?php

declare(strict_types=1);

namespace App\CellSetup;

use Dotenv\Dotenv;
use RuntimeException;

/** The one file with the keys of a cell. Only its owner on the server may read it. What stands in it already is never changed. */
final class SetupFile
{
    /** @var array<string, string> */
    private array $values;

    public function __construct(public readonly string $path)
    {
        $this->values = array_map(strval(...), is_file($path) ? Dotenv::parse((string) file_get_contents($path)) : []);
    }

    public function get(string $key): string
    {
        return $this->values[$key] ?? '';
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return $this->values;
    }

    /**
     * @param  array<string, string>  $wanted
     * @return int How many were empty and are filled now
     */
    public function fill(array $wanted): int
    {
        $new = array_filter($wanted, fn (string $v, string $k): bool => $v !== '' && $this->get($k) === '', ARRAY_FILTER_USE_BOTH);

        if ($new === []) {
            return 0;
        }

        $text = is_file($this->path) ? (string) file_get_contents($this->path) : '';

        foreach ($new as $key => $value) {
            preg_match('/^[A-Za-z0-9 _.,:\/+=@-]*$/', $value) === 1 || throw new RuntimeException("{$key} has a sign that the file cannot hold.");
            $line = "{$key}=\"{$value}\"";
            $text = preg_match("/^{$key}=.*$/m", $text) === 1 ? (string) preg_replace("/^{$key}=.*$/m", $line, $text) : rtrim($text, "\n").($text === '' ? '' : "\n").$line."\n";
        }

        // Closed before the first key stands in it, and never half written.
        $next = $this->path.'.'.bin2hex(random_bytes(4));
        $mask = umask(0o077);
        $written = file_put_contents($next, $text);
        umask($mask);

        if ($written === false || ! rename($next, $this->path)) {
            throw new RuntimeException('The file with the keys could not be written.');
        }

        $this->values = [...$this->values, ...$new];

        return count($new);
    }

    /** Nothing of the file may stand in a message. */
    public function hide(string $words): string
    {
        $secrets = array_filter($this->values, fn (string $v, string $k): bool => strlen($v) > 5 && preg_match('/KEY|PASSWORD|SECRET/', $k) === 1, ARRAY_FILTER_USE_BOTH);

        return str_replace(array_values($secrets), '(hidden)', $words);
    }
}
