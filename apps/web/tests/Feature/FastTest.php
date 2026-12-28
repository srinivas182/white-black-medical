<?php

declare(strict_types=1);

use App\Activity\ActivityLog;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Bills\CashDesk;
use App\Bills\OpenBills;
use App\Bills\PayWay;
use App\Centres\MenuNumbers;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\UpdateRules;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const FT_OWNER = '0821676001';

/** What the load test with 1 000 centres has found. See docs/testing/load.md. */
beforeEach(function (): void {
    $this->centre = openCentre('Sunrise', FT_OWNER);
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(fn () => StaffMember::query()->update(['status' => 'active', 'roles' => json_encode(['centre-owner', 'doctor-and-solo-gp'])]));
    $this->asked = function (string $path): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        at($this, FT_OWNER, $this->centre)->get($path)->assertOk();

        return count(DB::getQueryLog());
    };
});

it('counts the numbers of the menu once in a minute, and again as soon as anything is written', function (): void {
    $this->count = 0;
    $numbers = fn (string $role = 'nurse'): array => ($this->in)(function () use ($role): array {
        $me = StaffMember::query()->firstOrFail();
        $me->roles = [$role];

        return app(MenuNumbers::class)->of($this->centre, $me, false, fn (): array => ['n' => ++$this->count]);
    });
    expect([$numbers()['n'], $numbers()['n']])->toBe([1, 1]);
    // Somebody writes something down.
    ($this->in)(fn () => app(PriceBook::class)->add(['name' => 'Visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'exempt'], StaffMember::query()->firstOrFail()));
    expect([$numbers()['n'], $numbers()['n']])->toBe([2, 2]);
    // Another role sees own numbers at once.
    expect($numbers('receptionist')['n'])->toBe(3);
    // Reading leaves a line in the log. That is no reason to count again.
    ($this->in)(fn () => app(ActivityLog::class)->centre(StaffMember::query()->firstOrFail(), 'patient.opened', ['person' => 'x']));
    expect($numbers()['n'])->toBe(2);
    // Something of another centre is none either.
    $other = openCentre('Sunset', '0821676002');
    app()->forgetScopedInstances();
    app(CentreContext::class)->run($other->id, fn () => StaffMember::query()->update(['status' => 'active']));
    expect($numbers()['n'])->toBe(2);
    $this->travel(61)->seconds();
    expect($numbers()['n'])->toBe(4);
});

it('forgets nothing when the work is undone, and forgets when it is saved', function (): void {
    $round = fn (): mixed => cache()->get("menu-round:{$this->centre->id}");
    $before = $round();

    try {
        ($this->in)(function (): void {
            StaffMember::query()->update(['status' => 'active']);

            throw new RuntimeException('Stop');
        });
    } catch (RuntimeException) {
    }

    expect($round())->toBe($before);
    ($this->in)(fn () => StaffMember::query()->update(['status' => 'active']));
    expect($round())->not->toBe($before);
});

it('asks the database much less for the second page', function (): void {
    foreach (app(UpdateRules::class)->all as $u) {
        Update::query()->create(['key' => $u['key'], 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $first = ($this->asked)('/centre/patients');
    $second = ($this->asked)('/centre/patients');
    expect($first)->toBeGreaterThan(90)->and($second)->toBeLessThan($first / 2);
});

it('works out all open bills before it puts the first ones in order', function (): void {
    ($this->in)(function (): void {
        $me = StaffMember::query()->firstOrFail();
        $visit = app(PriceBook::class)->add(['name' => 'Visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'exempt'], $me);
        app(PriceBook::class)->set($visit, Payer::Cash, 10_000, Country::of('ZA')->today()->toDateString(), null, Country::of('ZA'), $me);
        $p = app(PatientBook::class)->register(new PatientDetails('Sipho', 'Khumalo', '1980-01-01', 'male', 'none', null, null, 'cash', null), [], 40, $me);
        $bills = array_map(fn (int $i) => app(BillMaker::class)->make(new BillDraft($p->id, 'cash', $me->id, [['service' => $visit->id, 'quantity' => 1]], '', '', '', 10_000, (string) str()->uuid()), $this->centre, $me), range(1, 4));
        app(CashDesk::class)->receive($bills[0], PayWay::Card, 10_000, (string) str()->uuid(), Country::of('ZA'), $me);
        app(CashDesk::class)->receive($bills[1], PayWay::Card, 2_500, (string) str()->uuid(), Country::of('ZA'), $me);
        DB::flushQueryLog();
        DB::enableQueryLog();
        expect(OpenBills::first('> 0', ['day' => 'asc', 'number' => 'asc'], 2)->all())->toBe([$bills[1]->id => 7_500, $bills[2]->id => 10_000]);
        // The fence between the two steps. Without it: 70 seconds with 60 000 paid bills.
        expect(DB::getQueryLog()[0]['query'])->toContain('offset 0');
        expect(OpenBills::first('<> 0', ['number' => 'desc'], 30)->keys()->all())->toBe([$bills[3]->id, $bills[2]->id, $bills[1]->id]);
    });
});

it('has the index for the newest lines of a centre, and it is finished', function (): void {
    // Built beside the work. When that is stopped in the middle, an index is left that is there and does not work.
    expect(DB::selectOne("select i.indisvalid as ok, pg_get_indexdef(i.indexrelid) as words from pg_index i where i.indexrelid = 'activities_centre_id_id_index'::regclass"))->ok->toBeTrue()->words->toContain('(centre_id, id)');
});

it('shows the other messages when one old message cannot be read any more', function (): void {
    ($this->in)(function (): void {
        $all = ['template' => 'visit_reminder', 'phone' => '+27821234567', 'ways' => ['sms'], 'way' => 'sms', 'state' => 'sent'];
        CentreMessage::create([...$all, 'values' => ['centre' => 'Sunrise']]);
    });
    at($this, FT_OWNER, $this->centre)->get('/centre/messages')->assertInertia(fn (AssertableInertia $p) => $p->where('messages', fn ($m): bool => collect($m)->contains(fn (array $x): bool => $x['text'] === 'This old message cannot be shown any more.')));
});
