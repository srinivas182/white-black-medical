<?php

declare(strict_types=1);

use App\Care\VitalSigns;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\WardEase\NextPerson;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardCare;

const EASE_OWNER = '0821980001';
const EASE_GRACE = '0821980002';
const EASE_THABO = '0821980003';
const EASE_DESK = '0821980004';
const EASE_DOCTOR = '0821980005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 22:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', EASE_OWNER, 'hospital');

    foreach (['wards', 'ward-round', 'ward-nurse', 'ward-ease'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[EASE_GRACE, 'Grace', ['ward-nurse']], [EASE_THABO, 'Thabo', ['ward-nurse']], [EASE_DESK, 'Rita', ['receptionist']], [EASE_DOCTOR, 'Dr Zulu', ['ward-doctor']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $of = fn (string $name): string => StaffMember::query()->get()->firstWhere('name', $name)->id;
        [$this->grace, $this->thabo, $this->rita] = [$of('Grace'), $of('Thabo'), $of('Rita')];
        $ward = Ward::create(['name' => 'Ward A'])->id;

        // Bed 10 comes after bed 2, as on a walk.
        foreach ([['Nomvula', '2'], ['Sipho', '10'], ['Lwazi', '1'], ['Thandi', '3']] as $i => [$first, $bed]) {
            $patient = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', '1980-02-20', 'male', 'none', null, null, 'cash', null, null), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $patient, 'why' => 'A test', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $patient, 'bed_id' => Bed::create(['ward_id' => $ward, 'name' => $bed])->id, 'from_at' => now()->subDay(), 'until_at' => null, 'given_by' => $owner->id]);
            $this->{$first} = $stay;
        }
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/shift');
    $this->post = fn (string $path, array $said, string $by = EASE_GRACE) => ($this->as)($by)->post("/centre/{$path}", ['key' => (string) str()->uuid(), ...$said]);
    $this->next = fn (string $stay, string $by = EASE_GRACE): ?array => ($this->as)($by)->get("/centre/stays/{$stay}/chart")->assertOk()->viewData('page')['props']['chart']['next'];
    $this->plan = fn (string $stay, string $at) => ($this->post)("stays/{$stay}/plan", ['kind' => 'measure', 'at' => "2027-09-20T{$at}", 'every' => 240])->assertSessionHasNoErrors();
    $this->person = fn (string $stay, string $words = 'Slept well'): array => ['stay' => $stay, 'words' => $words, 'key' => (string) str()->uuid()];
});

it('leads from bed to bed, and walks past nobody', function (): void {
    foreach (['Lwazi' => '22:10', 'Nomvula' => '21:40', 'Sipho' => '22:30', 'Thandi' => '23:45'] as $who => $at) {
        ($this->plan)($this->{$who}, $at);
    }

    // Thandi in bed 3 sleeps until 23:45. Whoever is late is not visited twice before the others.
    expect(($this->next)($this->Lwazi))->toMatchArray(['id' => $this->Nomvula, 'name' => 'Nomvula Dube', 'place' => 'Ward A, bed 2', 'left' => 1, 'at' => '2027-09-20 21:40', 'minutes' => -20])
        ->and(($this->next)($this->Nomvula))->toMatchArray(['id' => $this->Sipho, 'left' => 1])
        ->and(($this->next)($this->Thandi))->toMatchArray(['id' => $this->Sipho, 'left' => 2])
        ->and(($this->next)($this->Sipho))->toMatchArray(['id' => $this->Lwazi, 'left' => 1]);
    ($this->post)("stays/{$this->Lwazi}/vitals", ['pulse' => '70'])->assertSessionHasNoErrors();
    expect(($this->in)(fn () => VitalSigns::query()->count()))->toBe(1)->and(($this->next)($this->Nomvula)['id'])->toBe($this->Sipho);
});

it('leads to my own people, as long as I have some', function (): void {
    ($this->plan)($this->Lwazi, '22:10');
    ($this->plan)($this->Sipho, '22:10');
    expect(($this->next)($this->Nomvula)['id'])->toBe($this->Sipho);
    ($this->post)("stays/{$this->Lwazi}/care/take", [])->assertSessionHasNoErrors();
    expect(($this->next)($this->Nomvula))->toMatchArray(['id' => $this->Lwazi, 'left' => 0])->and(($this->next)($this->Nomvula, EASE_THABO)['id'])->toBe($this->Sipho)->and(($this->next)($this->Lwazi))->toBeNull();
});

it('knows an empty walk, and somebody who has left', function (): void {
    expect(NextPerson::after('x', [], []))->toBeNull()
        ->and(NextPerson::after('gone', [['id' => 'a', 'name' => 'A', 'place' => null]], ['a' => true]))->toBe(['id' => 'a', 'name' => 'A', 'place' => null, 'left' => 0]);
});

it('is gone when it is off', function (): void {
    ($this->plan)($this->Sipho, '22:10');
    ($this->post)("stays/{$this->Sipho}/care/take", []);
    Update::query()->where('key', 'ward-ease')->update(['state' => 'back']);
    expect(($this->next)($this->Nomvula))->toBeNull();
    ($this->post)('beds/shift/hand-over', ['to' => $this->thabo, 'people' => [($this->person)($this->Sipho)]])->assertNotFound();
});

describe('the end of a shift', function (): void {
    beforeEach(function (): void {
        ($this->post)("stays/{$this->Sipho}/care/take", []);
        ($this->post)("stays/{$this->Nomvula}/care/take", []);
    });

    it('offers everybody with own words, and nobody is alone before the other one has them', function (): void {
        ($this->post)('beds/shift/hand-over', ['to' => $this->thabo, 'people' => [($this->person)($this->Sipho, 'Turn him at 23:00'), ($this->person)($this->Nomvula, 'Asks for her son')]])->assertSessionHasNoErrors();
        $people = collect(($this->as)(EASE_THABO)->get('/centre/beds/shift')->viewData('page')['props']['shift']['people'])->keyBy('id');
        expect($people[$this->Sipho]['nurse']['name'])->toBe('Grace')->and($people[$this->Sipho]['offered'])->toMatchArray(['id' => $this->thabo, 'words' => 'Turn him at 23:00', 'by' => 'Grace'])->and($people[$this->Nomvula]['offered']['words'])->toBe('Asks for her son');
        ($this->post)("stays/{$this->Sipho}/care/take", [], EASE_THABO);
        $people = collect(($this->as)(EASE_THABO)->get('/centre/beds/shift')->viewData('page')['props']['shift']['people'])->keyBy('id');
        expect($people[$this->Sipho]['nurse']['name'])->toBe('Thabo')->and($people[$this->Nomvula]['nurse']['name'])->toBe('Grace');
    });

    it('is all or nothing, and only for whom I look after', function (): void {
        $said = [($this->person)($this->Sipho), ($this->person)($this->Lwazi)];
        ($this->post)('beds/shift/hand-over', ['to' => $this->thabo, 'people' => $said]);
        expect(($this->in)(fn () => WardCare::query()->where('kind', 'give')->count()))->toBe(0);
        ($this->post)('beds/shift/hand-over', ['to' => $this->thabo, 'people' => [($this->person)($this->Sipho), ($this->person)($this->Nomvula, ' ')]])->assertSessionHasErrors('people.1.words');
        ($this->post)('beds/shift/hand-over', ['to' => $this->rita, 'people' => [($this->person)($this->Sipho)]])->assertSessionHasErrors('to');
        ($this->post)('beds/shift/hand-over', ['to' => $this->thabo, 'people' => []])->assertSessionHasErrors('people');
        ($this->post)('beds/shift/hand-over', ['to' => $this->thabo, 'people' => [($this->person)($this->Sipho)]], EASE_DESK)->assertForbidden();
        expect(($this->in)(fn () => WardCare::query()->where('kind', 'give')->count()))->toBe(0);
    });

    it('counts once when somebody taps twice', function (): void {
        $said = ['to' => $this->thabo, 'people' => [($this->person)($this->Sipho)]];
        ($this->post)('beds/shift/hand-over', $said)->assertSessionHasNoErrors();
        ($this->post)('beds/shift/hand-over', $said);
        expect(($this->in)(fn () => WardCare::query()->where('kind', 'give')->count()))->toBe(1);
    });
});

it('leads a doctor on only after the note of today', function (): void {
    $round = fn (string $stay): array => ($this->as)(EASE_DOCTOR)->get("/centre/stays/{$stay}/round")->assertOk()->viewData('page')['props']['round'];
    $patient = ($this->in)(fn () => Stay::query()->findOrFail($this->Nomvula)->patient_id);
    $story = fn (): ?array => ($this->as)(EASE_DOCTOR)->get("/centre/patients/{$patient}/story")->assertOk()->viewData('page')['props']['nextRound'];
    // Without a note somebody can still be passed: he is at the X-ray.
    expect($round($this->Lwazi)['next']['id'])->toBe($this->Nomvula)->and($round($this->Nomvula)['next']['id'])->toBe($this->Thandi)->and($round($this->Sipho)['next']['id'])->toBe($this->Lwazi)->and($story())->toBeNull();
    ($this->as)(EASE_DOCTOR)->post("/centre/patients/{$patient}/notes", ['key' => (string) str()->uuid(), 'body' => ['found' => 'Slept well'], 'closed' => false, 'about_day' => '2027-09-20']);
    expect($round($this->Nomvula)['seen'])->not->toBeNull()->and($story())->toMatchArray(['id' => $this->Lwazi, 'left' => 2]);
});
