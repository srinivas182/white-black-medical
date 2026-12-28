<?php

declare(strict_types=1);

namespace App\Inbox;

/** Numbers of the list of results and of sets of tests, from packages/domain/inbox.json. */
final readonly class InboxRules
{
    public int $mostSets;

    /** An older order is not offered as "same as last time" */
    public int $lastDays;

    /** Somebody stands in for at most so many days */
    public int $standDays;

    public int $aheadDays;

    public int $mostRows;

    public int $weeks;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->mostSets, $this->lastDays, $this->standDays, $this->aheadDays, $this->mostRows, $this->weeks] = [$data['mostSets'], $data['lastDays'], $data['standDays'], $data['aheadDays'], $data['mostRows'], $data['weeks']];
    }
}
