<?php

declare(strict_types=1);

namespace App\Desk;

/** Words and limits of the desk without internet, from packages/domain/desk.json. */
final readonly class DeskRules
{
    /** @var array<string, string> */
    public array $kinds;

    public string $lost;

    public int $oldestDays;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->kinds = $data['kinds'];
        $this->lost = $data['lost'];
        $this->oldestDays = $data['oldestDays'];
    }

    /** Also for what nobody can open any more. */
    public function title(string $kind): string
    {
        return $kind === 'lost' ? $this->lost : ($this->kinds[$kind] ?? $kind);
    }
}
