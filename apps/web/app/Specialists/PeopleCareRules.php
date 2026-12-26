<?php

declare(strict_types=1);

namespace App\Specialists;

/** Words and limits for counsellor, midwife and home visits, from packages/domain/people-care.json. */
final readonly class PeopleCareRules
{
    /** @var array<string, mixed> */
    public array $counsel;

    /** @var array<string, mixed> */
    public array $births;

    /** @var array<string, mixed> */
    public array $rounds;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->counsel = $data['counsel'];
        $this->births = $data['births'];
        $this->rounds = $data['rounds'];
    }

    /** @return array<string, string> Signs of danger, the ones that cannot wait first */
    public function signs(bool $baby): array
    {
        $list = $this->births[$baby ? 'baby' : 'mother'];

        return [...$list['now'], ...$list['soon']];
    }
}
