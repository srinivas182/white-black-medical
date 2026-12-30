<?php

declare(strict_types=1);

use App\Access\Ability;
use App\Access\HqAbility;
use App\Buying\BuyRequest;
use App\Buying\Order;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Http\Controllers\Controller;
use App\Http\Middleware\OwnLimit;
use App\Identity\Phone;
use App\Shop\Vendor;
use App\Support\HelpRequest;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\UpdateRules;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Security of our own program. It goes through every address that exists, so a new page without a guard fails here.
 * It does not replace a test by people from outside.
 */
const SEC_OWNER = '0821400001';
const SEC_PORTER = '0821400002';
const SEC_STRANGER = '0821400003';
const NOBODY = '0192f000-0000-7000-8000-000000000000';

/** Open for everybody, with the reason. A new one has to be written here, by a person who thought about it. */
const OPEN = [
    'family' => 'Somebody of the family, with a link and a code. See App\\Wards\\NewsDoor.',
    '/' => 'goes to the sign-in', 'sign-in' => 'the door', 'sign-in/code' => 'the door', 'up' => 'the hosting looks if we live', 'sanctum/csrf-cookie' => 'a mark for forms',
    'privacy' => 'words for everybody', 'support' => 'words for everybody', 'get-the-app' => 'words for everybody', 'delete-account' => 'the stores want it open', 'join' => 'a new centre asks', 'sell' => 'a new vendor asks', 'language' => 'the choice of a language', 'words/{lang}' => 'our texts',
    'desk' => 'an empty page that works without internet, the data stay locked on the computer', 'desk-helper.js' => 'part of it',
    'looks/{centre}/{mark}.png' => 'logos', 'shop/photos/{photo}.jpg' => 'photos of products', 'pay/{word}' => 'a secret word in the link', 'screen' => 'a code for the screen in the waiting room', 'screen/state' => 'the same',
    'over' => 'a hospital that takes a patient over, with a code of one time', 'advice' => 'a doctor outside, with a code and a phone number', 'rx' => 'a pharmacy, with a code', 'next' => 'the next doctor whom the patient named, with a link and a code', 'scheme' => 'one person at a medical aid, with a link and a code', 'inspector' => 'one inspector, with a link and a code', 'reader' => 'a doctor or a native speaker who reads our texts, with a link and a code. Nothing of a centre or a patient, see TestWordsTest', 'carry' => 'a courier, with the code on the outside of one bag. No patient', 'drop' => 'whoever brings a parcel, with the code on its outside. No patient, no medicine', 'lab' => 'a laboratory, with a code', 'call' => 'a link to one call', 'interpreter/{code}' => 'a link to one call',
    'demo' => 'only on a test system', 'writes' => 'the hosting asks which of two sites works, yes or no', 'api/site' => 'the other site of this cell, with a signature', 'api/hooks' => 'other services, with a signature', 'api/machines' => 'machines of a laboratory, each with a key of its own, see LabMachinesTest', 'api/monitors' => 'a monitor has a key of its own, can only put numbers in, and gets nothing back', 'api/fhir' => 'other systems, each with a key of its own, see ExchangeTest', 'pulse' => 'yes or no for a service outside', 'api/cells' => 'other cells, with a signature', 'api/v1/sign-in' => 'the door', 'api/v1/look-around' => 'only on a test system', 'api/v1/words' => 'our texts', '_inertia/devtools' => 'only on a developer computer',
];

/** Pages that everybody who works in a centre may open, also a porter. */
const FOR_THE_TEAM = ['centre', 'centre/help', 'centre/help/films', 'centre/help/learn', 'centre/quality', 'centre/checks/policies', 'centre/safety', 'centre/safety/report', 'centre/practice', 'centre/mine', 'centre/prices', 'centre/work', 'centre/my-share', 'centre/beds', 'centre/beds/clean', 'centre/beds/kitchen', 'centre/beds/menu', 'centre/beds/plan'];

/** Steps for everybody of the team. They only reach something of the person, or they are reports. */
const TEAM_STEPS = '~^centre/(counsel/close|arrive|home|help|practice|mine|safety/(report|notices)|work/leaves|quality/(tasks|lessons)|statements|my-share)(/|$)~';

/** @return list<array{Route, string}> */
function allRoutes(string $start = ''): array
{
    $found = [];

    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS', 'QUERY', 'PATCH']) as $method) {
            str_starts_with($route->uri(), $start) && $found[] = [$route, $method];
        }
    }

    return $found;
}

/** @param  array<string, string>  $ids */
function addressOf(Route $route, array $ids = []): string
{
    // A step such as "yes|no" needs one of its own words, else the address does not exist and nothing is tested.
    $any = function (string $name) use ($route): string {
        $rule = $route->wheres[$name] ?? null;

        return match (true) {
            $rule === 'w[0-9a-f]{15}' => 'w0123456789abcde',
            $rule === '[A-Z]{2}' => 'ZA',
            $rule !== null && str_starts_with($rule, '\d{4}-') => '2027-01-04',
            $rule === null, str_contains($rule, 'a-f'), str_contains($rule, '\\da-') => NOBODY,
            preg_match('~^\(?[\w-]+(\|[\w-]+)*\)?$~', $rule) === 1 => explode('|', trim($rule, '()'))[0],
            str_contains($rule, 'A-Z') || str_contains($rule, 'a-z') => 'abcdefgh',
            default => '1',
        };
    };

    return '/'.ltrim((string) preg_replace_callback('/\{(\w+)\??\}/', fn (array $m): string => $ids[$m[1]] ?? $any($m[1]), $route->uri()), '/');
}

function isOpen(string $uri): bool
{
    foreach (array_keys(OPEN) as $known) {
        if ($uri === $known || ($known !== '/' && str_starts_with($uri, "{$known}/"))) {
            return true;
        }
    }

    return false;
}

beforeEach(function (): void {
    Storage::fake('local');
    $this->allOn = function (): void {
        foreach (array_keys(app(UpdateRules::class)->all) as $key) {
            Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        }

        app()->forgetScopedInstances();
    };
    // Limits have their own test. Here they would hide the answer.
    $this->withoutMiddleware(OwnLimit::class);
});

it('has a door in front of every address, or a written reason why not', function (): void {
    $bare = [];

    foreach (allRoutes() as [$route, $method]) {
        $guards = implode(' ', $route->gatherMiddleware());

        if (! str_contains($guards, 'auth') && ! isOpen($route->uri())) {
            $bare[] = "{$method} {$route->uri()}";
        }

        // Who can be asked without a sign-in, can be asked a million times. So there is a limit.
        if (! str_contains($guards, 'auth') && $method !== 'GET' && ! str_contains($guards, 'throttle') && ! str_starts_with($route->uri(), 'demo') && $route->uri() !== '/') {
            $bare[] = "no limit: {$method} {$route->uri()}";
        }
    }

    expect($bare)->toBe([]);
});

it('lets nobody in without a sign-in', function (): void {
    ($this->allOn)();
    $in = [];

    foreach (allRoutes() as [$route, $method]) {
        if (isOpen($route->uri())) {
            continue;
        }

        app()->forgetScopedInstances();
        auth()->forgetGuards();
        $answer = $this->call($method, addressOf($route));
        $shut = match ($answer->getStatusCode()) {
            302 => str_ends_with((string) $answer->headers->get('Location'), '/sign-in'), 401 => true, default => false,
        };
        $shut || $in[] = "{$method} {$route->uri()}: {$answer->getStatusCode()}";
    }

    expect($in)->toBe([]);
});

it('gives a patient no way into a centre, a shop or HQ', function (): void {
    ($this->allOn)();
    $in = [];

    foreach (['centre', 'vendor', 'hq', 'ambulance'] as $place) {
        foreach (allRoutes($place) as [$route, $method]) {
            $answer = at($this, SEC_STRANGER)->from('/x')->call($method, addressOf($route));
            $shut = $answer->getStatusCode() === 404 || ($answer->getStatusCode() === 302 && preg_match('~/(start|sell)$~', (string) $answer->headers->get('Location')) === 1);
            $shut || $in[] = "{$method} {$route->uri()}: {$answer->getStatusCode()} {$answer->headers->get('Location')}";
        }
    }

    expect($in)->toBe([]);
});

it('gives a porter only what everybody of the team may see', function (): void {
    ($this->allOn)();
    $centre = openCentre('Sunrise', SEC_OWNER, 'hospital');
    app(CentreContext::class)->run($centre->id, function (): void {
        app(Team::class)->invite(Phone::from(SEC_PORTER), 'Pam Porter', ['porter-cleaning-and-kitchen'], StaffMember::query()->sole());
        StaffMember::query()->update(['status' => 'active']);
    });
    [$open, $broken] = [[], []];

    foreach (allRoutes('centre') as [$route, $method]) {
        $answer = at($this, SEC_PORTER, $centre)->from('/x')->call($method, addressOf($route));
        $status = $answer->getStatusCode();
        $status === 200 && ! in_array($route->uri(), FOR_THE_TEAM, true) && $open[] = "{$method} {$route->uri()}";
        $status >= 500 && $broken[] = "{$method} {$route->uri()}: ".mb_substr((string) $answer->exception?->getMessage(), 0, 160);
        // Something was done for a person without a right.
        $status === 302 && (session('message')['kind'] ?? '') === 'done' && preg_match(TEAM_STEPS, $route->uri()) !== 1 && $open[] = "{$method} {$route->uri()}";
        session()->forget(['errors', 'message']);
    }

    expect($open)->toBe([])->and($broken)->toBe([]);
});

/** The words of a method and of all own methods it calls. */
function wordsOf(ReflectionClass $class, string $method, array &$seen = []): string
{
    if (isset($seen[$method]) || ! $class->hasMethod($method)) {
        return '';
    }

    $seen[$method] = true;
    $found = $class->getMethod($method);

    if (in_array($found->getDeclaringClass()->getName(), [Controller::class], true)) {
        return '';
    }

    $text = implode('', array_slice(file((string) $found->getFileName()) ?: [], (int) $found->getStartLine() - 1, (int) $found->getEndLine() - (int) $found->getStartLine() + 1));
    preg_match_all('/(?:\$this->|self::|static::)(\w+)\(/', $text, $calls);

    foreach (array_unique($calls[1]) as $next) {
        $text .= wordsOf($class, $next, $seen);
    }

    return $text;
}

it('asks in every step of a centre and of HQ if this person may do it', function (): void {
    $bare = [];

    foreach ([...allRoutes('centre'), ...allRoutes('hq'), ...allRoutes('api/v1/centres')] as [$route, $method]) {
        $uri = (string) preg_replace('~^api/v1/centres/\{centre\}~', 'centre', $route->uri());

        if (! is_string($route->getAction('controller')) || in_array($uri, FOR_THE_TEAM, true) || preg_match(TEAM_STEPS, $uri) === 1) {
            continue;
        }

        [$controller, $action] = array_pad(explode('@', $route->getAction('controller')), 2, '__invoke');
        $text = wordsOf(new ReflectionClass($controller), $action);
        // The passport asks inside, with the needs of each page. See App\Sharing\SharedPassport.
        str_contains($text, 'SharedPassport') || preg_match('/->allow\(|->may\(|abort_unless\(|abort_if\(|authorize\(/', $text) === 1 || $bare[] = "{$method} {$route->uri()}";
    }

    expect($bare)->toBe([]);
});

it('never opens anything of another centre, not with the right number either', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => SEC_OWNER, 'name' => 'Theirs', '--finance' => '', '--scripts' => true, '--talks' => true, '--steps' => true, '--specialists' => true, '--trips' => '', '--beds' => '', '--coming' => '', '--operations' => '', '--theatre' => true, '--theatre-stock' => '', '--monitors' => true, '--count' => true, '--sleep' => true, '--access' => '', '--cleans' => '', '--news' => '', '--round' => '', '--nurse' => '', '--day' => '', '--home' => true, '--after' => true, '--close' => true, '--lead' => '', '--stay-bill' => '', '--claims' => '', '--stay-claims' => true, '--hospital-report' => true, '--medicines' => '', '--cases' => '', '--paper' => true, '--shelf' => true, '--cupboards' => '', '--scans' => true, '--giving' => true, '--ambulances' => '', '--first-hour' => '', '--emergency-board' => true, '--after-care' => ''])->assertSuccessful();
    $this->artisan('demo:centre', ['phone' => '0821400009', 'name' => 'Theirs too', '--claims' => '', '--link' => true, '--answers' => true, '--better' => true, '--trial' => true, '--money' => '', '--proof' => true, '--matching' => true, '--codes' => true, '--inspectors' => true, '--quality' => '0821400077', '--checks' => true, '--tests' => '', '--outside' => '', '--repeats' => '', '--late' => true, '--shelf' => true])->assertSuccessful();
    $this->artisan('demo:centre', ['phone' => '0821400008', 'name' => 'Theirs as well', '--sign' => '0821400088', '--lab-quality' => '', '--machines' => true, '--lab-trial' => ''])->assertSuccessful();
    $this->artisan('demo:centre', ['phone' => '0821400007', 'name' => 'Theirs again', '--letters' => '0821400066', '--exchange' => true, '--employers' => '', '--follow' => '0821400066', '--inbox' => true])->assertSuccessful();
    $this->artisan('demo:teach', ['owner' => '0821400007', '--ask' => true])->assertSuccessful();
    $theirs = Centre::query()->orderBy('created_at')->get();
    $this->artisan('demo:shop', ['phone' => '0831400001', 'name' => 'Shop'])->assertSuccessful();
    ($this->allOn)();
    $first = $theirs->firstOrFail();
    $in = fn (Centre $c, Closure $work): mixed => app(CentreContext::class)->run($c->id, $work);
    // Orders, help and invoices are read by two sides, so row security cannot guard them. They need one each.
    $in($first, function () use ($first): void {
        $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        $to = ['address' => 'x', 'person' => 'x', 'phone' => 'x', 'note' => ''];
        $ask = BuyRequest::create(['asked_by' => $owner->id, 'why' => '', 'delivery' => $to, 'lines' => []]);
        Order::create(['for_centre_id' => $first->id, 'vendor_id' => Vendor::query()->firstOrFail()->id, 'request_id' => $ask->id, 'centre_name' => 'Theirs', 'delivery' => $to, 'total_cents' => 100, 'pay_way' => 'later', 'return_days' => 14, 'pay_days' => 30, 'store_days' => 2, 'answer_by' => now(), 'stage' => 'on_way', 'sent_at' => now()]);
    });
    at($this, SEC_OWNER, $first)->post('/centre/help', ['topic' => 'other', 'words' => 'A question of ours']);
    // The stranger may do everything in the own centre, so only the wall between the centres stops the hand.
    $mine = openCentre('Mine', SEC_STRANGER, 'hospital');
    $roles = array_column(array_filter(json_decode((string) file_get_contents(base_path('../../packages/domain/roles.json')), true), fn (array $r): bool => in_array($r['group'], ['centre', 'care-team', 'laboratory', 'hospital'], true)), 'key');
    $in($mine, fn () => DB::table('staff_members')->update(['roles' => json_encode($roles), 'status' => 'active']));

    $tables = ['caresheet' => 'care_sheets', 'hourline' => 'hour_lines', 'afterrule' => 'after_rules', 'nextreport' => 'next_reports', 'nextdoor' => 'next_doors', 'sleeprule' => 'sleep_rules', 'billstay' => 'stays', 'stayitem' => 'stay_items', 'leadrule' => 'lead_rules', 'homesheet' => 'home_sheets', 'homepaper' => 'home_papers', 'homewords' => 'home_words', 'countlist' => 'theatre_count_lists', 'theatresample' => 'theatre_samples', 'theatreplace' => 'theatre_places', 'monitor' => 'monitors', 'monitorlink' => 'monitor_links', 'monitormark' => 'monitor_marks', 'arrival' => 'arrivals', 'arrivaltask' => 'arrival_tasks', 'arrivalbay' => 'arrival_bays', 'theatrecase' => 'theatre_cases', 'theatreuse' => 'theatre_uses', 'theatreform' => 'theatre_forms', 'operation' => 'operations', 'operationsheet' => 'operation_sheets', 'operationwords' => 'operation_words', 'hourform' => 'hour_forms', 'carrier' => 'ambulance_links', 'ambulance' => 'ambulance_asks', 'gate' => 'ambulance_places', 'medicinegive' => 'medicine_gives', 'roundrule' => 'medicine_round_rules', 'scandevice' => 'scan_devices', 'scanname' => 'scan_names', 'scanlabel' => 'scan_labels', 'cupboard' => 'shelf_places', 'stocktrip' => 'ward_stock_trips', 'stockuse' => 'ward_stock_uses', 'stockmove' => 'shelf_moves', 'staymedicine' => 'stay_medicines', 'medicinetalk' => 'medicine_talks', 'homemedicine' => 'home_medicines', 'medicinelist' => 'medicine_lists', 'medicinerisk' => 'medicine_risk_rules', 'dayline' => 'day_lines', 'patientneed' => 'patient_needs', 'roundquestion' => 'round_questions', 'wardscore' => 'ward_score_rules', 'wardgap' => 'ward_gaps', 'wardlate' => 'ward_lates', 'wardnumber' => 'ward_numbers', 'caseask' => 'case_asks', 'casepaper' => 'case_papers', 'casecount' => 'case_counts', 'wardcall' => 'ward_calls', 'wardtask' => 'ward_tasks', 'wardset' => 'ward_sets', 'relative' => 'family_people', 'pause' => 'visit_breaks', 'mark' => 'bed_marks', 'peek' => 'ward_openings', 'pricelist' => 'stay_lists', 'piece' => 'stay_items', 'admission' => 'admissions', 'coming' => 'stay_plans', 'sheet' => 'stay_papers', 'thing' => 'stay_things', 'ward' => 'wards', 'bed' => 'beds', 'stay' => 'stays', 'shift' => 'ward_shifts', 'duty' => 'ward_duties', 'check' => 'own_checks', 'pilot' => 'lab_trials', 'pair' => 'lab_trial_rows', 'stand' => 'result_stand_ins', 'bundle' => 'order_sets', 'say' => 'lab_says', 'patient' => 'patients', 'example' => 'code_examples', 'ask' => 'claim_asks', 'again' => 'repeat_asks', 'proof' => 'claim_papers', 'appeal' => 'claim_appeals', 'opening' => 'claim_doors', 'asking' => 'claim_questions', 'inspection' => 'inspections', 'pickup' => 'lab_pickups', 'dossier' => 'inspection_files', 'wish' => 'inspection_asks', 'defect' => 'inspection_findings', 'employer' => 'employers', 'contact' => 'employer_people', 'hand' => 'employer_workers', 'group' => 'employer_days', 'seat' => 'employer_seats', 'fitness' => 'fit_papers', 'account' => 'employer_invoices', 'repair' => 'lab_fixes', 'guide' => 'lab_methods', 'edition' => 'lab_method_versions', 'policy' => 'lab_methods', 'remit' => 'remits', 'one' => 'remit_lines', 'gone' => 'bill_let_gos', 'payplan' => 'pay_plans', 'mark' => 'quality_marks', 'risk' => 'quality_risks', 'task' => 'quality_tasks', 'list' => 'quality_lists', 'system' => 'exchange_systems', 'training' => 'trainings', 'visit' => 'visits', 'order' => 'orders', 'help' => 'help_requests', 'plan' => 'care_plans', 'talk' => 'talks', 'bill' => 'bills', 'product' => 'products', 'machine' => 'centre_machines', 'room' => 'rooms', 'member' => 'staff_members', 'person' => 'staff_members', 'place' => 'queue_places', 'drawer' => 'drawers', 'script' => 'prescriptions', 'incident' => 'incidents', 'note' => 'notes', 'buy' => 'buy_requests', 'sample' => 'lab_samples', 'image' => 'image_orders', 'file' => 'image_files', 'draft' => 'note_helps', 'work' => 'lab_works', 'phrase' => 'lab_phrases', 'sentence' => 'plain_phrases', 'follow' => 'follow_ups', 'claim' => 'claims', 'trip' => 'trips', 'codes' => 'code_lists', 'bag' => 'lab_bags', 'invoice' => 'hq_invoices', 'item' => 'shelf_items', 'stock' => 'shelf_stock', 'cost' => 'centre_costs', 'service' => 'services', 'list' => 'quality_lists', 'statement' => 'doctor_statements', 'test' => 'lab_tests', 'payment' => 'payments', 'infection' => 'infections', 'lesson' => 'lessons', 'task' => 'quality_tasks', 'way' => 'ways', 'line' => 'bank_lines', 'repeat' => 'cost_repeats', 'set' => 'vital_signs', 'treatment' => 'treatments'];
    $ids = [];

    foreach ($tables as $name => $table) {
        foreach ($theirs as $c) {
            $ids[$name] ??= $in($c, fn (): ?string => ($id = DB::table($table)->value('id')) === null ? null : (string) $id);
        }
    }

    $ids['cupboard'] = $in($first, fn (): ?string => DB::table('shelf_places')->whereNotNull('ward_id')->value('id'));

    expect(count(array_filter($ids)))->toBeGreaterThan(30)->and($ids)->toMatchArray(['order' => Order::query()->sole()->id, 'help' => HelpRequest::query()->latest()->firstOrFail()->id]);
    $ids = array_filter($ids);
    $print = fn (): array => $theirs->map(fn (Centre $c): array => $in($c, fn (): array => array_map(fn (string $t): string => (string) DB::table($t)->selectRaw("md5(coalesce(string_agg(t::text, '' order by t::text), '')) as mark")->from("{$t} as t")->value('mark'), array_values(array_unique($tables)))))->all();
    $before = $print();
    [$open, $broken, $owner] = [[], [], 0];

    foreach (allRoutes('centre') as [$route, $method]) {
        if (! str_contains($route->uri(), '{') || array_intersect(array_keys($ids), $route->parameterNames()) === []) {
            continue;
        }

        $address = addressOf($route, $ids);
        $answer = at($this, SEC_STRANGER, $mine)->from('/x')->call($method, $address);
        $kind = session('message')['kind'] ?? '';
        $answer->getStatusCode() >= 500 && $broken[] = "{$method} {$route->uri()}: ".mb_substr((string) $answer->exception?->getMessage(), 0, 160);
        // A product of the store is for every centre.
        ($answer->getStatusCode() === 200 || ($answer->getStatusCode() === 302 && $kind === 'done')) && $route->uri() !== 'centre/store/{product}' && $open[] = "{$method} {$route->uri()}: {$answer->getStatusCode()}";
        session()->forget(['errors', 'message']);

        // The same address opens for the owner. Else this test would prove nothing.
        $owner += $method === 'GET' && at($this, SEC_OWNER, $first)->get($address)->getStatusCode() === 200 ? 1 : 0;
    }

    expect($open)->toBe([])->and($broken)->toBe([])->and($owner)->toBeGreaterThan(12)->and($print())->toBe($before);
});

it('sends the guards of a browser with every page, and keeps nothing on a shared computer', function (): void {
    $centre = openCentre('Sunrise', SEC_OWNER);
    $page = at($this, SEC_OWNER, $centre)->get('/centre')->assertOk();
    $page->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')->assertHeader('Cache-Control', 'no-store, private');
    expect((string) $page->headers->get('Content-Security-Policy'))->toContain("default-src 'self'")->toContain("frame-ancestors 'none'")->not->toContain('unsafe')
        // The pages for the back button are locked.
        ->and($page->viewData('page')['encryptHistory'] ?? null)->toBeTrue();
    $cookies = array_filter($page->headers->getCookies(), fn (Cookie $c): bool => str_contains($c->getName(), 'session'));
    expect($cookies)->not->toBe([]);

    foreach ($cookies as $cookie) {
        expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax');
    }

    // After sign-out the key to them is thrown away. The same after thirty quiet minutes.
    $this->followingRedirects()->post('/sign-out')->assertInertia(fn ($p) => $p->component('SignIn'))->assertViewHas('page', fn (array $p): bool => ($p['clearHistory'] ?? false) === true);
    $this->flushSession();
    at($this, SEC_OWNER, $centre)->withSession(['second_step_at' => now()->subMinutes(31)->getTimestamp()])->get('/centre')->assertRedirect('/second-step');
    expect(session('inertia.clear_history'))->toBeTrue();
});

it('answers only under our own address, so a link in a message is never the one of a criminal', function (): void {
    config(['platform.hosts' => ['app.example.co.za']]);
    $this->get('http://evil.example/sign-in')->assertStatus(400);
    $this->get('http://app.example.co.za/sign-in')->assertOk();
    $this->get('http://10.0.0.7/up')->assertOk();
});

it('believes the load balancer who asks, and nobody else', function (): void {
    $ask = fn (string $from): array => tap([], function (&$found) use ($from): void {
        $this->call('GET', 'http://localhost/privacy', server: ['REMOTE_ADDR' => $from, 'HTTP_X_FORWARDED_FOR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https']);
        $found = [request()->ip(), request()->isSecure()];
    });
    TrustProxies::at(['10.0.0.0/8']);

    try {
        expect($ask('10.0.0.7'))->toBe(['203.0.113.9', true])->and($ask('198.51.100.4'))->toBe(['198.51.100.4', false]);
    } finally {
        TrustProxies::at(config()->array('platform.trusted_proxies'));
    }
});

it('has no key, password or real number in the code', function (): void {
    exec('git -C '.escapeshellarg(base_path('../..')).' ls-files', $files, $failed);
    expect($failed)->toBe(0)->and(count($files))->toBeGreaterThan(500);
    $signs = [
        'private key' => '/-----BEGIN (RSA |EC |OPENSSH |)PRIVATE KEY-----/', 'AWS' => '/\bAKIA[0-9A-Z]{16}\b/', 'GitHub' => '/\b(ghp|gho|ghs|github_pat)_[A-Za-z0-9_]{30,}/', 'live payment key' => '/\b(sk|rk)_live_[A-Za-z0-9]{8,}/',
        'Slack' => '/\bxox[bpas]-[A-Za-z0-9-]{20,}/', 'Google' => '/\bAIza[0-9A-Za-z_-]{35}\b/', 'app key' => '/^(APP_KEY|PHONE_INDEX_KEY)=\S+/m', 'password' => '/^[A-Z_]*(PASSWORD|SECRET)=(?!null\b)\S+/m',
    ];
    $found = [];

    foreach ($files as $file) {
        $path = base_path("../../{$file}");

        if (! is_file($path) || filesize($path) > 1_500_000 || preg_match('/\.(png|jpg|ico|woff2?|ttf|pdf|webm|mp3)$/', $file) === 1 || $file === 'apps/web/tests/Feature/SecurityTest.php') {
            continue;
        }

        $text = (string) file_get_contents($path);

        foreach ($signs as $name => $sign) {
            preg_match($sign, $text) === 1 && $found[] = "{$name}: {$file}";
        }
    }

    // Also not one of the files that never belong into the repository.
    expect($found)->toBe([])->and(array_values(array_filter($files, fn (string $f): bool => preg_match('~(^|/)\.env$|\.pem$|\.p12$|\.jks$|google-services\.json$~', $f) === 1)))->toBe([]);
});

it('gives no right to a role by accident', function (): void {
    // Outside people, patients and vendors never get a right inside a centre, and no role of a centre gets one at HQ.
    $roles = json_decode((string) file_get_contents(base_path('../../packages/domain/roles.json')), true);

    foreach ($roles as $role) {
        $centre = array_filter(Ability::cases(), fn (Ability $a): bool => $a !== Ability::ReportIncident && $a->allowed([$role['key']]));
        $hq = array_filter(HqAbility::cases(), fn (HqAbility $a): bool => $a->allowed($role['key']));
        in_array($role['group'], ['patient', 'outside', 'store', 'hq'], true) && expect($centre)->toBe([], "{$role['key']} in a centre");
        $role['group'] !== 'hq' && expect($hq)->toBe([], "{$role['key']} at HQ");
    }

    expect(count($roles))->toBeGreaterThan(50);
});
