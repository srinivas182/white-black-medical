<?php

declare(strict_types=1);

namespace App\Scripts;

/** The limits and words in packages/domain/script.json. Our reading of section 22A and regulation 33, which a lawyer has to check. */
final class ScriptRules
{
    /** @var array<string, mixed>|null */
    private ?array $all = null;

    public function number(string $key): int
    {
        return (int) $this->all()[$key];
    }

    /** @return list<string> */
    public function keys(string $list): array
    {
        return array_map(strval(...), array_keys((array) $this->all()[$list]));
    }

    public function repeats(string $schedule): int
    {
        return (int) $this->all()['schedules'][$schedule]['repeats'];
    }

    public function days(string $schedule): int
    {
        return (int) $this->all()['schedules'][$schedule]['days'];
    }

    /** @return array{title: string, unit: string} */
    public function form(string $key): array
    {
        return $this->all()['forms'][$key];
    }

    public function stop(string $key): string
    {
        return $this->all()['stops'][$key];
    }

    /** 28 → twenty-eight. Schedule 6 wants the quantity in words, so nobody adds a nought. */
    public static function inWords(int $n): string
    {
        $small = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = [2 => 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

        return match (true) {
            $n < 20 => $small[$n],
            $n < 100 => $tens[intdiv($n, 10)].($n % 10 === 0 ? '' : '-'.$small[$n % 10]),
            $n < 1000 => $small[intdiv($n, 100)].' hundred'.($n % 100 === 0 ? '' : ' and '.self::inWords($n % 100)),
            default => (string) $n,
        };
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        return $this->all ??= json_decode((string) file_get_contents(base_path('../../packages/domain/script.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
