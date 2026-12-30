<?php

declare(strict_types=1);

namespace App\HospitalReports;

/** One ward, or the whole hospital, while it is counted. Holds who is in it, so it never leaves this folder. */
final class Group
{
    /** @var array<string, true> */
    public array $people = [];

    /** @var array<string, true> People who were not planned */
    public array $unplanned = [];

    /** Nights in which somebody lay here. */
    public int $nights = 0;

    /** Of the nights that were counted: beds that could be used, and taken ones. */
    public int $offered = 0;

    public int $taken = 0;

    /** @var array<string, true> */
    public array $days = [];

    /** @var array<string, int> Nights for each stay that has ended here */
    public array $stays = [];

    /** @var list<int> Minutes */
    public array $bed = [];

    /** @var list<int> Minutes */
    public array $going = [];

    public int $infections = 0;
}
