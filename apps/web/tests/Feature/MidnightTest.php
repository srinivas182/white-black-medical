<?php

declare(strict_types=1);

use App\Bills\DayReport;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

const NIGHT_OWL = '0821111111';

it('keeps the zone of a moment on the way to the database', function (): void {
    $moment = Carbon::parse('2027-01-05 00:00', 'Africa/Johannesburg');

    expect(DB::selectOne('select extract(epoch from ?::timestamptz) as at', [$moment])->at)->toEqual($moment->getTimestamp());
});

it('puts a drawer that opens after midnight on the new day', function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 00:20', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => NIGHT_OWL]);
    $centre = Centre::query()->sole();

    app(CentreContext::class)->run($centre->id, function () use ($centre): void {
        $owner = StaffMember::query()->oldest()->firstOrFail();
        expect(app(DayReport::class)->paper($centre, '2027-01-04', $owner)['stillOpen'])->toBe([])
            ->and(app(DayReport::class)->paper($centre, '2027-01-05', $owner)['stillOpen'])->toHaveCount(1);
    });
});
