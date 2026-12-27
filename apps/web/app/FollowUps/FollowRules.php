<?php

declare(strict_types=1);

namespace App\FollowUps;

/** Numbers of follow-ups and of results that cannot wait, from packages/domain/follow.json. */
final readonly class FollowRules
{
    /** Minutes until the next person is asked */
    public int $handMinutes;

    public int $mostHands;

    /** A test without a result shows after so many days */
    public int $openDays;

    /** Look for the paper of an outside laboratory after so many days */
    public int $outsideDays;

    /** Late by so many days: every doctor sees it */
    public int $strayDays;

    public int $mostDays;

    public int $weeks;

    public int $oftenDays;

    public int $often;

    /** @var array<string, string> */
    public array $handWords;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->handMinutes, $this->mostHands, $this->openDays, $this->outsideDays, $this->strayDays] = [$data['handMinutes'], $data['mostHands'], $data['openDays'], $data['outsideDays'], $data['strayDays']];
        [$this->mostDays, $this->weeks, $this->oftenDays, $this->often, $this->handWords] = [$data['mostDays'], $data['weeks'], $data['oftenDays'], $data['often'], $data['handWords']];
    }
}
