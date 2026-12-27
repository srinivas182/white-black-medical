<?php

declare(strict_types=1);

namespace App\Plain;

/** Heads, next steps, languages and numbers from packages/domain/plain.json. */
final readonly class PlainRules
{
    /** @var array<string, array{title: string, note: string, area: string}> */
    public array $heads;

    /** @var array<string, array{title: string, dated: bool}> */
    public array $nexts;

    /** @var array<string, string> */
    public array $langs;

    public int $answerHours;

    public int $openDays;

    /** For "we want to do something about it" */
    public int $openDaysTalk;

    /** After so many days somebody has to tell the patient */
    public int $tellDays;

    /** Older ones do not come back on the list */
    public int $tellUntil;

    public int $voiceSeconds;

    public int $voiceKilobytes;

    /** Questions of a patient without an answer in between */
    public int $mostOpen;

    public int $mostLines;

    /** Older values on the page of one result */
    public int $points;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->heads, $this->nexts, $this->langs] = [$data['heads'], $data['nexts'], $data['langs']];
        $rules = $data['rules'];
        [$this->answerHours, $this->openDays, $this->openDaysTalk, $this->points] = [$rules['answerHours'], $rules['openDays'], $rules['openDaysTalk'], $rules['points']];
        [$this->tellDays, $this->tellUntil] = [$rules['tellDays'], $rules['tellUntil']];
        [$this->voiceSeconds, $this->voiceKilobytes, $this->mostOpen, $this->mostLines] = [$rules['voiceSeconds'], $rules['voiceKilobytes'], $rules['mostOpen'], $rules['mostLines']];
    }
}
