<?php

declare(strict_types=1);

use App\Launch\LaunchRules;
use App\SafetyReview\ReviewDesk;
use App\SafetyReview\ReviewPoint;
use App\SafetyReview\SafetyReview;
use App\SafetyReview\ThreatBook;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const SR_A = '0820000001';
const SR_B = '0820000002';
const SR_HELP = '0820000003';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 09:30', new DateTimeZone('Africa/Johannesburg')));
    hqMember();
    hqMember('hq-compliance-and-privacy', SR_B);
    hqMember('hq-support', SR_HELP);
    $this->ask = function (string $kind = 'care', int $days = 30): array {
        at($this, SR_A)->post('/hq/safety-review', ['kind' => $kind, 'name' => 'Thandi Nkosi', 'company' => 'Safe Care Check', 'work' => 'Ten years of clinical safety', 'scope' => 'Wards on the test system, made-up patients only', 'days' => $days, 'outside' => true])->assertSessionHas('message.kind', 'done');

        return session('reviewer_door');
    };
    // A browser without an account.
    $this->guest = function (): void {
        auth()->logout();
        $this->flushSession();
        app()->forgetScopedInstances();
    };
    $this->enter = function (array $door, bool $free = true): void {
        ($this->guest)();
        $this->get($door['link'])->assertRedirect('/reviewer');
        $this->post('/reviewer/open', ['code' => strtolower($door['code'])])->assertRedirect('/reviewer')->assertSessionMissing('message');
        $free && $this->post('/reviewer/free', ['free' => true])->assertSessionHasNoErrors();
    };
    $this->point = fn (array $more = []): array => [...['kind' => 'care', 'area' => 'medicine', 'weight' => 'serious', 'title' => 'The allergy is not seen', 'words' => 'On a small phone it stands below the fold.', 'threat' => null, 'key' => (string) Str::uuid()], ...$more];
    $this->step = fn (string $phone, string $step, array $more = []) => at($this, $phone)->post('/hq/safety-review/points/'.ReviewPoint::query()->orderByDesc('number')->firstOrFail()->id."/{$step}", ['words' => 'It stands at the top now.', 'proof' => 'AllergyTest', 'key' => (string) Str::uuid(), ...$more]);
    $this->state = fn (): string => ReviewPoint::query()->with('lines')->orderByDesc('number')->firstOrFail()->state('2027-01-05');
    $this->desk = fn (): ReviewDesk => app(ReviewDesk::class);
});

it('opens for one person with a link and a code, and shows nothing before this person says that he is from outside', function (): void {
    $door = ($this->ask)();
    ($this->guest)();
    $page = fn () => $this->get('/reviewer')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->viewData('page')['props']['page'];
    expect($page())->toBeNull();
    // Only the link, or only the code, opens nothing.
    $this->post('/reviewer/open', ['code' => $door['code']])->assertSessionHas('message.kind', 'stopped');
    $this->get($door['link']);
    expect($page())->toBeNull();
    ($this->enter)($door, false);
    expect($page())->toMatchArray(['free' => false, 'threats' => [], 'points' => [], 'dangers' => null]);
    $this->post('/reviewer/found', ($this->point)())->assertSessionHas('message.kind', 'stopped');
    $this->post('/reviewer/free', ['free' => false])->assertSessionHasErrors('free');
    $this->post('/reviewer/free', ['free' => true]);
    expect($page()['dangers']['all'])->toBeGreaterThan(1300)->and(count($page()['threats']))->toBe($page()['dangers']['all']);
    // We keep only prints of the link and the code.
    expect(json_encode(DB::table('safety_reviews')->get()))->not->toContain(basename($door['link']))->not->toContain(str_replace('-', '', $door['code']));
});

it('closes after five wrong codes, on its last day, after an hour, and at once when HQ stops it', function (): void {
    $door = ($this->ask)();
    ($this->guest)();
    $this->get($door['link']);
    foreach (range(1, 5) as $i) {
        $this->post('/reviewer/open', ['code' => 'WRONG-WRONG'])->assertSessionHas('message.kind', 'stopped');
    }
    $this->post('/reviewer/open', ['code' => $door['code']])->assertSessionHas('message.kind', 'stopped');

    $door = ($this->ask)('care', 14);
    ($this->enter)($door);
    expect($this->get('/reviewer')->viewData('page')['props']['page'])->not->toBeNull();
    $this->travel(61)->minutes();
    expect($this->get('/reviewer')->viewData('page')['props']['page'])->toBeNull();
    ($this->enter)($door);
    $r = SafetyReview::query()->orderByDesc('number')->firstOrFail();
    $open = ['reviewer' => session('reviewer')];
    at($this, SR_A)->post("/hq/safety-review/{$r->id}/stop")->assertSessionHas('message.kind', 'done');
    auth()->logout();
    $this->withSession($open)->post('/reviewer/found', ($this->point)())->assertSessionHas('message.kind', 'stopped');
    expect(ReviewPoint::query()->count())->toBe(0);
    $door = ($this->ask)('care', 14);
    $this->travel(15)->days();
    ($this->guest)();
    $this->get($door['link']);
    $this->post('/reviewer/open', ['code' => $door['code']])->assertSessionHas('message.kind', 'stopped');
});

it('lets only somebody from outside close what somebody from outside has found', function (): void {
    $door = ($this->ask)();
    ($this->enter)($door);
    $said = ($this->point)(['threat' => 1]);
    $this->post('/reviewer/found', $said)->assertSessionHas('message.kind', 'done');
    // A double tap writes one.
    $this->post('/reviewer/found', $said);
    expect(ReviewPoint::query()->sole()->threat)->toBe(1);
    ($this->step)(SR_A, 'keep', ['until' => '2027-02-01'])->assertSessionHas('message.kind', 'stopped');
    ($this->step)(SR_A, 'fixed', ['proof' => ''])->assertSessionHasErrors('proof');
    ($this->step)(SR_A, 'fixed')->assertSessionHas('message.kind', 'done');
    ($this->step)(SR_B, 'judge', ['good' => true])->assertSessionHas('message.kind', 'stopped');
    expect(($this->state)())->toBe('fixed')->and(($this->desk)()->hasSerious())->toBeTrue();
    // Not good yet: open again. Repaired again, and now it is good.
    $id = ReviewPoint::query()->sole()->id;
    ($this->enter)($door);
    $this->post("/reviewer/points/{$id}", ['good' => false, 'words' => 'Still below on the smallest phone.', 'key' => (string) Str::uuid()])->assertSessionHas('message.kind', 'done');
    expect(($this->state)())->toBe('open');
    ($this->step)(SR_A, 'fixed');
    ($this->enter)($door);
    $this->post("/reviewer/points/{$id}", ['good' => true, 'words' => 'Seen on three phones.', 'key' => (string) Str::uuid()]);
    expect(($this->state)())->toBe('closed')->and(($this->desk)()->hasSerious())->toBeFalse();
});

it('asks a second person for what we found ourselves, and lets something small wait with a day', function (): void {
    at($this, SR_A)->post('/hq/safety-review/points', ($this->point)())->assertSessionHas('message.kind', 'done');
    ($this->step)(SR_A, 'fixed');
    ($this->step)(SR_A, 'judge', ['good' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->step)(SR_B, 'judge', ['good' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->state)())->toBe('closed');
    at($this, SR_A)->post('/hq/safety-review/points', ($this->point)(['weight' => 'small']));
    ($this->step)(SR_A, 'keep', ['until' => '2027-12-31'])->assertSessionHas('message.kind', 'stopped');
    ($this->step)(SR_A, 'keep', ['until' => '2027-02-01'])->assertSessionHas('message.kind', 'done');
    expect(($this->state)())->toBe('kept')->and(ReviewPoint::query()->with('lines')->orderByDesc('number')->firstOrFail()->state('2027-02-02'))->toBe('open');
    at($this, SR_HELP)->get('/hq/safety-review')->assertForbidden();
    at($this, SR_HELP)->post('/hq/safety-review/points', ($this->point)())->assertForbidden();
});

it('believes that a review has happened only when the person from outside says so', function (): void {
    expect(($this->desk)()->isReviewed())->toBeFalse();
    ($this->enter)(($this->ask)('security'));
    $this->post('/reviewer/finish', ['words' => 'I have looked at the doors and tried to get in.', 'sure' => true])->assertSessionHas('message.kind', 'done');
    // About security, not about the safety of care.
    expect(($this->desk)()->isReviewed())->toBeFalse();
    ($this->enter)(($this->ask)());
    $this->post('/reviewer/finish', ['words' => 'Good.', 'sure' => true])->assertSessionHasErrors('words');
    $this->post('/reviewer/finish', ['words' => 'I have looked at the wards, not at the laboratory.', 'sure' => true]);
    expect(($this->desk)()->isReviewed())->toBeTrue();
    $this->travel(366)->days();
    expect(($this->desk)()->isReviewed())->toBeFalse();
    // HQ has no address for it, and the demo never pretends it.
    expect(array_column(app(LaunchRules::class)->checks ?? [], 'key'))->toContain('review', 'serious');
    config(['platform.demo' => true]);
    $before = SafetyReview::query()->whereNotNull('finished_at')->count();
    $this->artisan('demo:review', ['phone' => SR_A])->assertSuccessful();
    expect(SafetyReview::query()->whereNotNull('finished_at')->count())->toBe($before);
    config(['platform.demo' => false]);
    $this->artisan('demo:review', ['phone' => SR_A])->assertFailed();
});

it('keeps what was found: the program can not change it or take it away', function (string $sql): void {
    at($this, SR_A)->post('/hq/safety-review/points', ($this->point)());
    expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class, 'permission denied');
})->with(['update review_points set weight = \'small\'', 'delete from review_points', 'delete from review_lines', 'update safety_reviews set name = \'x\'', 'delete from safety_reviews']);

it('reads our own list of dangers, and shows HQ found and closed by week', function (): void {
    $all = app(ThreatBook::class)->all();
    expect(count(array_unique(array_column($all, 'number'))))->toBe(count($all));
    config(['platform.demo' => true]);
    $this->artisan('demo:review', ['phone' => SR_A])->assertSuccessful();
    $page = at($this, SR_A)->get('/hq/safety-review')->assertOk()->viewData('page')['props'];
    expect($page['page']['points'])->toHaveCount(5)->and($page['page']['points'][0]['weight'])->toBe('serious')
        ->and(array_sum($page['page']['weeks']['found']))->toBe(5)->and(array_sum($page['page']['weeks']['closed']))->toBe(2)
        ->and($page['page']['reviewed'])->toBeFalse()->and($page['openReview'])->toBe(1);
});
