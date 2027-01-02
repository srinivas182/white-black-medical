<?php

declare(strict_types=1);

namespace App\Demo;

use App\Agents\Agent;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Counsel\CounselRoom;
use App\Counsel\ExtraLock;
use App\Identity\Account;
use App\Identity\Email;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Identity\TestCode;
use App\Partners\PartnerPerson;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Shop\VendorTeam;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\UpdateRules;
use App\Updates\Updates;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * One made-up person for each role, in five places that know each other. The list stands in packages/domain/demo-people.json.
 * Two sets with the same people: one for the team, one for our automatic tests.
 *
 * @phpstan-type Who array{end: string, role: string, name: string, place: string, words: string, born?: string}
 */
final readonly class DemoPeople
{
    public function __construct(private CentreContext $context, private Team $team, private VendorTeam $shopTeam, private TestCode $test) {}

    /** @return array{team: string, robot: string, places: array<string, string>, nobody: list<array{role: string, words: string}>, people: list<Who>} */
    public static function book(): array
    {
        /** @var array{team: string, robot: string, places: array<string, string>, nobody: list<array{role: string, words: string}>, people: list<Who>} */
        return json_decode((string) file_get_contents(base_path('../../packages/domain/demo-people.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * For the sign-in page of a test system: tap a person and try that role. Only numbers, never a code.
     *
     * @return ?list<array{title: string, people: list<array{phone: string, role: string, name: string, words: string, email: string, born: ?string}>}>
     */
    public function forSignIn(): ?array
    {
        $book = self::book();
        $last = end($book['people']);

        if (! $this->test->isOn() || $last === false || ! $this->partnerThere($book['team'].$last['end'])) {
            return null;
        }

        $titles = array_column((array) json_decode((string) file_get_contents(base_path('../../packages/domain/roles.json')), true, flags: JSON_THROW_ON_ERROR), 'title', 'key');

        return array_map(fn (string $key, string $title): array => [
            'title' => $title,
            'people' => array_values(array_map(fn (array $p): array => ['phone' => $book['team'].$p['end'], 'role' => (string) ($titles[$p['role']] ?? ucfirst($p['role'])), 'name' => $p['name'], 'words' => $p['words'], 'email' => self::email($p), 'born' => $p['born'] ?? null], array_filter($book['people'], fn (array $p): bool => $p['place'] === $key))),
        ], array_keys($book['places']), $book['places']);
    }

    /** @return list<string> What was made. A place that is there already stays as it is. */
    public function fill(bool $robot): array
    {
        $book = self::book();
        $front = $book[$robot ? 'robot' : 'team'];
        $of = fn (string $end): string => $front.$end;
        $name = fn (string $place): string => $book['places'][$place].($robot ? ' Robot' : '');
        $made = [];

        foreach ($book['people'] as $p) {
            $p['place'] === 'hq' && HqMember::query()->withoutGlobalScope('working')->updateOrCreate(['account_id' => Account::forPhone(Phone::from($of($p['end'])))->id], ['name' => $p['name'], 'role' => $p['role'], 'ended_at' => null]);
        }

        $centres = self::centres($of);

        foreach ($centres as $place => [$boss, $options]) {
            if ($this->centreOf($of($boss), $name($place)) === null && ! $this->hasRound($of($boss), $name($place))) {
                $this->place($of($boss), $name($place), $options);
                $made[] = $name($place);
            }

            $there = $this->centreOf($of($boss), $name($place));
            $there === null || $this->addTeam($there, array_filter($book['people'], fn (array $p): bool => $p['place'] === $place), $of);
        }

        if (! Vendor::query()->where('name', $name('shop'))->exists()) {
            $this->run('demo:shop', ['phone' => $of('60'), 'name' => $name('shop'), '--branches' => $of('61'), '--crew' => $of('62'), '--centre' => $of('02'), '--after' => true]);
            $made[] = $name('shop');
        }

        $this->addShopTeam(Vendor::query()->where('name', $name('shop'))->firstOrFail(), $book['people'], $of);

        foreach ($book['people'] as $p) {
            $this->addEmail(Account::forPhone(Phone::from($of($p['end']))), self::email($p, $robot));
        }

        if (! Agent::query()->where('account_id', Account::forPhone(Phone::from($of('84')))->id)->exists()) {
            $this->run('demo:agent', ['phone' => $of('84'), 'mark' => $robot ? 'Robot' : 'Demo']);
            $made[] = 'Agents';
        }

        // The last ones: the sign-in page shows the list when all are there.
        if (! $this->partnerThere($of('83'))) {
            $this->run('demo:home', ['patient' => $of('70'), 'helper' => $of('72')]);
            $this->run('demo:partner', ['phone' => $of('83'), 'name' => 'Bright Path'.($robot ? ' Robot' : '')]);
            $made[] = 'Patients and partners';
        }

        $this->everythingOn();

        return $made;
    }

    /**
     * A story changes things: a bed is taken, a bill is paid. Who tries the story again begins with a fresh place.
     * The same people work there, and no longer in the one before. What was written there stays.
     */
    public function again(string $place, bool $robot): string
    {
        $book = self::book();
        $front = $book[$robot ? 'robot' : 'team'];
        $of = fn (string $end): string => $front.$end;
        $base = $book['places'][$place].($robot ? ' Robot' : '');

        if ($place === 'shop') {
            // The shop has sold machines to the centre. A second shop cannot sell the same ones, so the centre is new too.
            $this->again('centre', $robot);
            $name = $this->next($base, 'vendors');
            $before = Vendor::query()->where(fn ($q) => $q->where('name', $base)->orWhereLike('name', "{$base}, round %"))->pluck('id')->all();
            $this->run('demo:shop', ['phone' => $of('60'), 'name' => $name, '--branches' => $of('61'), '--crew' => $of('62'), '--centre' => $of('02'), '--after' => true]);
            $this->addShopTeam(Vendor::query()->where('name', $name)->firstOrFail(), $book['people'], $of);
            VendorMember::query()->whereIn('vendor_id', $before)->update(['status' => 'stopped']);

            return $name;
        }

        [$boss, $options] = self::centres($of)[$place] ?? throw new RuntimeException("No such place: {$place}");
        $name = $this->next($base, 'centres');
        $mine = array_map(fn (array $p): string => Account::forPhone(Phone::from($of($p['end'])))->id, $book['people']);
        $before = DB::table('centres')->where(fn ($q) => $q->where('name', $base)->orWhereLike('name', "{$base}, round %"))->pluck('id')->all();
        $this->place($of($boss), $name, $options);
        DB::table('workplaces')->whereIn('account_id', $mine)->whereIn('centre_id', $before)->delete();
        DB::table('care_links')->whereIn('for_centre_id', $before)->whereIn('person_id', DB::table('people')->whereIn('account_id', $mine)->select('id'))->delete();
        DB::table('employer_doors')->whereIn('account_id', $mine)->whereIn('for_centre_id', $before)->delete();
        // Nobody books at an older round by mistake.
        DB::table('booking_places')->whereIn('for_centre_id', $before)->update(['open' => false]);
        $this->addTeam((string) $this->centreOf($of($boss), $name), array_filter($book['people'], fn (array $p): bool => $p['place'] === $place), $of);

        return $name;
    }

    /** @param  array<string, string|bool>  $options */
    private function place(string $phone, string $name, array $options): void
    {
        // The made-up days before today were lived without the newest functions. Each part turns on what it needs, and afterwards all are on.
        // It is one transaction, so nobody else sees a moment without them.
        DB::transaction(function () use ($phone, $name, $options): void {
            Update::query()->update(['state' => 'running', 'percent' => 0, 'first' => []]);
            app(Updates::class)->forget();
            $this->run('demo:centre', ['phone' => $phone, 'name' => $name, ...$options]);
            $this->everythingOn();
        });
    }

    /** On the live system HQ gives new functions to a few centres first. Testers see all of them, also in a centre that has just joined. */
    private function everythingOn(): void
    {
        foreach (array_keys(app(UpdateRules::class)->all) as $key) {
            Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        }

        app(Updates::class)->forget();
    }

    private function next(string $base, string $table): string
    {
        return "{$base}, round ".(DB::table($table)->whereLike('name', "{$base}, round %")->count() + 2);
    }

    private function hasRound(string $phone, string $name): bool
    {
        return DB::table('workplaces')->join('centres', 'centres.id', '=', 'workplaces.centre_id')->where('account_id', Account::forPhone(Phone::from($phone))->id)->whereLike('centres.name', "{$name}, round %")->exists();
    }

    /** @param  Who  $p */
    public static function email(array $p, bool $robot = false): string
    {
        return ($robot ? 'robot' : 'team').$p['end'].'@example.com';
    }

    private function addEmail(Account $account, string $typed): void
    {
        $email = Email::from($typed);
        DB::table('account_emails')->insertOrIgnore(['account_id' => $account->id, 'email' => Crypt::encryptString((string) $email), 'email_index' => $email->index(), 'confirmed_at' => now()]);
    }

    /** Somebody has filled this test system before. */
    public function areHere(): bool
    {
        return $this->partnerThere(self::book()['team'].'83');
    }

    private function partnerThere(string $phone): bool
    {
        return PartnerPerson::query()->whereIn('account_id', Account::query()->where('phone_index', Phone::from($phone)->index())->select('id'))->exists();
    }

    private function centreOf(string $phone, string $name): ?string
    {
        $centre = DB::table('workplaces')->join('centres', 'centres.id', '=', 'workplaces.centre_id')->where('account_id', Account::forPhone(Phone::from($phone))->id)->where('centres.name', $name)->value('centres.id');

        return is_string($centre) ? $centre : null;
    }

    /**
     * @param  array<Who>  $people
     * @param  callable(string): string  $of
     */
    private function addTeam(string $centre, array $people, callable $of): void
    {
        $this->context->run($centre, function () use ($people, $of): void {
            $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());

            foreach ($people as $p) {
                $phone = Phone::from($of($p['end']));
                $member = StaffMember::query()->where('account_id', Account::forPhone($phone)->id)->first();

                if ($member === null) {
                    $this->team->invite($phone, $p['name'], [$p['role']], $owner);
                } elseif (! in_array($p['role'], $member->roles, true)) {
                    $member->update(['roles' => [...$member->roles, $p['role']]]);
                }

                // The made-up owners of a centre and a hospital are doctors too. Some demo parts take that role away.
                $member?->isOwner() && $p['place'] !== 'lab' && ! in_array('doctor-and-solo-gp', $member->roles, true) && $member->update(['roles' => [...$member->roles, 'doctor-and-solo-gp']]);
                // Each place has an owner with an own name. The others stand in old papers with the name they have.
                $member?->isOwner() && $member->update(['name' => $p['name']]);
            }

            // Private talks belong to the counsellor, and the owner cannot read them.
            $talks = StaffMember::query()->get()->first(fn (StaffMember $m): bool => ! $m->isOwner() && in_array('counsellor-psychologist-or-social-worker', $m->roles, true));
            $talks && ExtraLock::inside($owner, fn () => CounselRoom::query()->where('counsellor_id', $owner->id)->update(['counsellor_id' => $talks->id]));
        });
    }

    /**
     * @param  list<Who>  $people
     * @param  callable(string): string  $of
     */
    private function addShopTeam(Vendor $shop, array $people, callable $of): void
    {
        $by = $shop->members()->where('role', VendorMember::ADMIN)->firstOrFail();
        $there = $shop->members()->pluck('account_id')->all();

        foreach (array_filter($people, fn (array $p): bool => $p['place'] === 'shop' && $p['role'] !== 'driver') as $p) {
            $phone = Phone::from($of($p['end']));
            in_array(Account::forPhone($phone)->id, $there, true) || $this->shopTeam->invite($shop, $phone, $p['name'], $p['role'], $by);
        }
    }

    /** @param  array<string, string|bool>  $with */
    private function run(string $command, array $with): void
    {
        Artisan::call($command, $with) === 0 || throw new RuntimeException("{$command} did not work: ".Artisan::output());
    }

    /**
     * @param  callable(string): string  $of
     * @return array<string, array{string, array<string, string|bool>}> Who owns the place, and what stands in it
     */
    private static function centres(callable $of): array
    {
        return [
            'centre' => ['02', ['--look' => true, '--online' => true, '--history' => true, '--scripts' => true, '--shelf' => true, '--steps' => true, '--family' => $of('71'), '--call' => $of('71'), '--ahead' => true, '--talks' => true, '--says' => $of('70'), '--specialists' => true, '--work' => $of('14'), '--people' => $of('29'), '--quality' => $of('19'), '--checks' => true, '--letters' => $of('70'), '--finance' => $of('20'), '--claims' => $of('15'), '--money' => $of('72'), '--trips' => $of('24'), '--employers' => $of('80'), '--tests' => $of('31'), '--outside' => '', '--programmes' => true]],
            'lab' => ['30', ['--machines' => true, '--sign' => $of('33'), '--results' => $of('32'), '--lab-quality' => $of('36'), '--imaging' => $of('34'), '--reading' => $of('35')]],
            'hospital' => ['40', ['--scripts' => true, '--shelf' => true, '--beds' => $of('42'), '--coming' => $of('73'), '--cleans' => '', '--cases' => '', '--round' => $of('45'), '--nurse' => $of('43'), '--day' => $of('74'), '--medicines' => $of('51'), '--giving' => true, '--operations' => $of('48'), '--theatre' => true, '--theatre-stock' => $of('47'), '--home' => true, '--jobs' => $of('54'), '--leaving' => $of('53'), '--lead' => $of('44'), '--first-hour' => '', '--first-hour-doctor' => $of('46'), '--ambulances' => $of('81'), '--ambulance-crew' => $of('82'), '--after' => true, '--after-home' => $of('75'), '--count' => true, '--monitors' => true, '--sleep' => true, '--news' => '', '--emergency-board' => true, '--after-care' => '', '--stay-bill' => '', '--claims' => '', '--stay-claims' => true]],
        ];
    }
}
