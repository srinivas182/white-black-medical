<?php

declare(strict_types=1);

namespace App\Lab;

/** Words and limits of orders and samples, from packages/domain/lab.json. Nothing here says which test needs what: that is the handbook of the laboratory. */
final readonly class LabRules
{
    /** @var array<string, string> */
    public array $tubes;

    /** @var array<string, string> */
    public array $keeps;

    /** @var array<string, string> */
    public array $refusals;

    /** @var array<string, string> How a person was known */
    public array $ways;

    /** @var array<string, string> Why a result is signed alone */
    public array $alone;

    public int $mostTogether;

    public int $readDays;

    public int $callMinutes;

    public int $labelMinutes;

    public int $waitDays;

    public int $repeatDays;

    public int $doorDays;

    public int $openMinutes;

    public int $mostTests;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->tubes = $data['tubes'];
        $this->keeps = $data['keeps'];
        $this->refusals = $data['refusals'];
        $this->ways = $data['ways'];
        $this->alone = $data['alone'];
        $this->mostTogether = $data['mostTogether'];
        $this->readDays = $data['readDays'];
        $this->callMinutes = $data['callMinutes'];
        $this->labelMinutes = $data['labelMinutes'];
        $this->waitDays = $data['waitDays'];
        $this->repeatDays = $data['repeatDays'];
        $this->doorDays = $data['doorDays'];
        $this->openMinutes = $data['openMinutes'];
        $this->mostTests = $data['mostTests'];
    }
}
