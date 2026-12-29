<?php

declare(strict_types=1);

namespace App\Wards;

/** Words of beds and stays, from packages/domain/wards.json. */
final readonly class WardRules
{
    /** @var array<string, array{title: string, todo: string}> */
    public array $states;

    /** @var array<string, string> */
    public array $ways;

    public int $mostBeds;

    /** So many days a visit can become a stay after it began */
    public int $askDays;

    public int $planDays;

    /** A stay can be planned so many days ahead */
    public int $comingDays;

    /** So many days before it somebody who is not ready gets one reminder */
    public int $remindDays;

    public int $mostPapers;

    public int $mostThings;

    /** At one time */
    public int $mostValuables;

    /** @var array<string, string> Papers that show who somebody is */
    public array $documents;

    /** @var array<string, string> What a medical aid can say */
    public array $permissions;

    /** @var array<string, string> How something in a stay is counted */
    public array $units;

    /** People who may be told during one stay */
    public int $mostRelatives;

    /** Wrong codes until the page of the family closes */
    public int $newsTries;

    /** So long it stays open after the code */
    public int $newsMinutes;

    /** So many days after the stay it can still be read */
    public int $newsDaysAfter;

    /** @var array<string, string> What somebody may be told */
    public array $topics;

    /** @var array<string, array{title: string, topic: string}> */
    public array $news;

    /** So long after a stay whoever works only on the wards can still open the patient */
    public int $filesDays;

    public int $mostSets;

    /** In one set, and in one order */
    public int $mostLines;

    /** @var array<string, array{title: string, words: string}> How soon a doctor is needed */
    public array $urgencies;

    /** @var array<string, string> When a task has to be done */
    public array $dues;

    /** @var array<string, string> How a medical aid was asked */
    public array $askWays;

    /** Words for what a bed has */
    public int $mostMarks;

    public int $mostPrices;

    /** Of one thing in one estimate */
    public int $mostOf;

    /** @var array{keptHours: int, oldestDays: int, longestHours: int, mostNumbers: int, lines: int, why: array<string, string>, kinds: array<string, string>, steps: array<string, string>} A ward without network */
    public array $paper;

    /** @var array{graceMinutes: int, soonMinutes: int, shiftHours: int, mostTasks: int, mostSteps: int, mostBands: int, mostPoints: int, every: array<int, string>} Tasks by the hour, and the warning score */
    public array $nurse;

    /** @var array{needs: array<string, array{title: string, first: bool}>, lateMinutes: int, mostLines: int, mostQuestions: int, mostDishes: int, mostMeals: int, mostKinds: int} The day of a patient */
    public array $day;

    /** @var array{mostLines: int, mostNow: int, mostTimes: int, mostHome: int, mostParts: int, mostPoints: int, ways: array<string, string>, sources: array<string, string>, risks: array<string, string>} Medicines of a stay */
    public array $medicine;

    public function __construct(string $file)
    {
        /** @var array{states: array<string, array{title: string, todo: string}>, ways: array<string, string>, mostBeds: int, askDays: int, planDays: int, comingDays: int, remindDays: int, mostPapers: int, mostThings: int, mostValuables: int, documents: array<string, string>, permissions: array<string, string>, units: array<string, string>, mostRelatives: int, newsTries: int, newsMinutes: int, newsDaysAfter: int, topics: array<string, string>, news: array<string, array{title: string, topic: string}>, filesDays: int, mostSets: int, mostLines: int, urgencies: array<string, array{title: string, words: string}>, dues: array<string, string>, askWays: array<string, string>, mostMarks: int, mostPrices: int, mostOf: int, paper: array{keptHours: int, oldestDays: int, longestHours: int, mostNumbers: int, lines: int, why: array<string, string>, kinds: array<string, string>, steps: array<string, string>}, nurse: array{graceMinutes: int, soonMinutes: int, shiftHours: int, mostTasks: int, mostSteps: int, mostBands: int, mostPoints: int, every: array<int, string>}, day: array{needs: array<string, array{title: string, first: bool}>, lateMinutes: int, mostLines: int, mostQuestions: int, mostDishes: int, mostMeals: int, mostKinds: int}, medicine: array{mostLines: int, mostNow: int, mostTimes: int, mostHome: int, mostParts: int, mostPoints: int, ways: array<string, string>, sources: array<string, string>, risks: array<string, string>}} $data */
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->states, $this->ways, $this->mostBeds, $this->askDays, $this->planDays, $this->comingDays, $this->remindDays, $this->mostPapers, $this->mostThings, $this->mostValuables, $this->documents, $this->permissions, $this->units, $this->mostRelatives, $this->newsTries, $this->newsMinutes, $this->newsDaysAfter, $this->topics, $this->news, $this->filesDays, $this->mostSets, $this->mostLines, $this->urgencies, $this->dues, $this->askWays, $this->mostMarks, $this->mostPrices, $this->mostOf, $this->paper, $this->nurse, $this->day, $this->medicine] = [$data['states'], $data['ways'], $data['mostBeds'], $data['askDays'], $data['planDays'], $data['comingDays'], $data['remindDays'], $data['mostPapers'], $data['mostThings'], $data['mostValuables'], $data['documents'], $data['permissions'], $data['units'], $data['mostRelatives'], $data['newsTries'], $data['newsMinutes'], $data['newsDaysAfter'], $data['topics'], $data['news'], $data['filesDays'], $data['mostSets'], $data['mostLines'], $data['urgencies'], $data['dues'], $data['askWays'], $data['mostMarks'], $data['mostPrices'], $data['mostOf'], $data['paper'], $data['nurse'], $data['day'], $data['medicine']];
    }
}
