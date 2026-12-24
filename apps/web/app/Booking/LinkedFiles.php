<?php

declare(strict_types=1);

namespace App\Booking;

use App\Centres\Centre;
use App\Diary\Visit;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Builder;

/** The files of a person at centres, as far as the account may see them. */
final readonly class LinkedFiles
{
    public function __construct(private CentreContext $context) {}

    /**
     * @template T
     *
     * @param  callable(Centre, CareLink): T  $work
     * @return ?T Null: the centre is closed.
     */
    public function inside(CareLink $link, callable $work): mixed
    {
        $centre = Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->find($link->for_centre_id);

        return $centre === null ? null : $this->context->run($centre->id, fn (): mixed => $work($centre, $link));
    }

    /** @return Builder<Visit> */
    public function seen(CareLink $link): Builder
    {
        return Visit::query()->where('patient_id', $link->patient_id)->when(! $link->seesAll(), fn ($q) => $q->where('link_id', $link->id));
    }
}
