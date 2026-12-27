<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Claims\CodeChoice;
use App\Claims\CodeExample;
use App\Claims\CodeList;
use App\Claims\CodeReturn;
use App\Claims\CodeWords;
use App\Country\Country;
use App\Identity\Phone;
use App\Notes\Note;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

const CH_OWNER = '0821677001';
const CH_DOCTOR = '0821677002';
const CH_OTHER = '0821677003';
const CH_CLERK = '0821677004';
const CH_DESK = '0821677005';
const CH_NURSE = '0821677006';
// Made up. These are no real codes.
const CH_LIST = 'Code;Description;Valid_ICD10_ClinicalUse;Valid_ICD10_Primary;Gender;AgeFrom;AgeTo;SA_End_Date
QX1;Invented pain of the ear;N;N;U;;;
QX1.1;Invented pain of the ear, left;Y;Y;U;;;
QX1.2;Invented pain of the ear, right;Y;Y;U;;;
QX2.0;Invented cough, dry;Y;Y;U;;;
QX2.1;Invented cough with fever;Y;Y;U;;;
QX3.1;Invented swelling of the womb;Y;Y;F;;;
QX3.2;Invented swelling of the knee;Y;Y;M;;;
QX3.3;Invented swelling of the knee in a child;Y;Y;;0;12;
QX3.4;Invented old swelling of the knee;Y;Y;;;;20200101
QX4.0;Invented pain, all over;Y;N;U;;;
';

beforeEach(function (): void {
    Storage::fake(config('platform.papers_disk'));
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', CH_OWNER);
    $this->turn = function (bool $on): void {
        Update::query()->delete();
        $on && Update::query()->create(['key' => 'code-hints', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $on && Update::query()->create(['key' => 'claims', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)(true);
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->ids = [];
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[CH_DOCTOR, 'Dr Bongi', 'doctor-and-solo-gp'], [CH_OTHER, 'Dr Cele', 'doctor-and-solo-gp'], [CH_CLERK, 'Femi', 'billing-and-claims'], [CH_DESK, 'Eve', 'receptionist'], [CH_NURSE, 'Dora', 'nurse']] as [$phone, $name, $role]) {
            $this->ids[$phone] = app(Team::class)->invite(Phone::from($phone), $name, [$role], $this->owner)->id;
        }

        StaffMember::query()->update(['status' => 'active']);
        $book = app(PriceBook::class);
        $country = Country::of('ZA');
        $this->visit = $book->add(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'], $this->owner);
        $this->shot = $book->add(['name' => 'Injection', 'kind' => 'treatment', 'minutes' => 10, 'vat_kind' => 'standard'], $this->owner);
        $book->set($this->visit, Payer::MedicalAid, 50000, '2027-09-06', null, $country, $this->owner);
        $book->set($this->shot, Payer::MedicalAid, 10000, '2027-09-06', null, $country, $this->owner);
        $this->sipho = app(PatientBook::class)->register(new PatientDetails('Sipho', 'Khumalo', '1980-05-01', 'male', 'none', null, '+27821234577', 'medical_aid', ['scheme' => 'Test Scheme', 'plan' => 'Basic', 'member' => '12345', 'dependant' => '00']), [], 40, $this->owner)->id;
    });
    $this->bill = function (array $change = []): string {
        at($this, CH_DESK, $this->centre)->post("/centre/patients/{$this->sipho}/bill", ['key' => (string) str()->uuid(), 'payer' => 'medical_aid', 'doctor' => $this->ids[CH_DOCTOR], 'lines' => [['service' => $this->visit->id, 'quantity' => 1]], 'expected' => 50000, ...$change])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn () => Bill::query()->latest('number')->firstOrFail()->id);
    };
    $this->claim = fn (string $bill): Claim => ($this->in)(fn () => Claim::query()->with('bill')->where('bill_id', $bill)->sole());
    $this->as = fn (string $who) => at($this, $who, $this->centre)->from('/centre/claims');
    $this->keys = function (string $id, string $who = CH_CLERK): array {
        $keys = [];
        ($this->as)($who)->get("/centre/claims/{$id}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$keys): void {
            $keys = array_column($p->toArray()['props']['claim']['problems'], 'key');
        });

        return $keys;
    };
    $this->list = function (): void {
        ($this->as)(CH_CLERK)->post('/centre/claims/setup/lists', ['title' => 'Test list', 'source' => 'Made up for this test', 'may' => true, 'file' => UploadedFile::fake()->createWithContent('codes.csv', CH_LIST)])->assertSessionHas('message.title', '10 codes are read');
        ($this->as)(CH_CLERK)->post('/centre/claims/setup/lists/'.($this->in)(fn () => CodeList::query()->sole()->id))->assertSessionHas('message.kind', 'done');
    };
    // Everything that a claim needs, once.
    $this->setUp = function (): void {
        ($this->list)();
        ($this->as)(CH_CLERK)->put('/centre/claims/setup/numbers', ['centre' => '1234567', 'people' => [$this->ids[CH_DOCTOR] => ['practice' => '7654321', 'registration' => 'MP 1']]])->assertSessionHas('message.kind', 'done');
        ($this->as)(CH_CLERK)->put("/centre/claims/setup/services/{$this->visit->id}", ['code' => 'x1'])->assertSessionHas('message.kind', 'done');
        ($this->as)(CH_DESK)->put("/centre/claims/patients/{$this->sipho}/member", ['member' => 'Khumalo S'])->assertSessionHas('message.kind', 'done');
        ($this->as)(CH_DESK)->post("/centre/claims/patients/{$this->sipho}/agree", ['yes' => true, 'way' => 'paper'])->assertSessionHas('message.kind', 'done');
        ($this->as)(CH_DESK)->post("/centre/claims/patients/{$this->sipho}/asked", ['way' => 'phone', 'active' => 'yes', 'left' => 'enough', 'amount' => '1 200', 'reference' => 'R1', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    };
    $this->confirm = fn (string $id, array $codes = ['QX1.1'], string $who = CH_DOCTOR) => ($this->as)($who)->put("/centre/claims/{$id}/codes", ['codes' => array_map(fn (string $c): array => ['code' => $c, 'words' => 'Words'], $codes)]);
    /** A signed note of today, and a claim that waits. */
    $this->wrote = function (string $think, string $who = CH_DOCTOR, bool $closed = false): string {
        $id = ($this->claim)(($this->bill)())->id;
        ($this->in)(fn () => Note::create(['patient_id' => $this->sipho, 'written_by' => $this->ids[$who], 'body' => ['reason' => 'Came today', 'think' => $think], 'closed' => $closed, 'about_day' => '2027-09-06', 'key' => (string) str()->uuid()]));

        return $id;
    };
    $this->hints = fn (string $id, string $who = CH_DOCTOR) => ($this->as)($who)->getJson("/centre/claims/{$id}/hints");
    $this->shown = fn (string $id): array => array_merge(...array_map(fn (array $g): array => array_column($g['options'], 'code'), ($this->hints)($id)->assertOk()->json('groups')) ?: [[]]);
    $this->take = fn (string $id, array $codes, array $more = [], string $who = CH_DOCTOR) => ($this->as)($who)->put("/centre/claims/{$id}/codes", ['codes' => array_map(fn (string $c): array => ['code' => $c, 'words' => 'Words'], $codes), ...$more]);
    $this->teach = fn (array $more = [], string $who = CH_DOCTOR) => ($this->as)($who)->from('/x')->post('/centre/claims/learning/examples', ['words' => 'Painful ear on the left', 'codes' => ['QX1.1'], 'why' => 'Say which side', 'made_up' => true, ...$more]);
});

it('reads what is there, what is absent, and what is not sure', function (): void {
    $w = app(CodeWords::class);
    $there = fn (string $t): array => array_column(array_filter($w->read($t), fn (array $x): bool => ! $x['no']), 'said');
    expect($there('Dry cough, no fever'))->toBe(['dry', 'cough'])->and($there('No fever or rash but a cough'))->toBe(['cough'])->and($there('Geen koors nie, hoes'))->toBe(['hoes'])
        // Said once that it is there.
        ->and($there('No fever today. Fever at night'))->toContain('fever')
        ->and([$w->isUnsure('Maybe a cold'), $w->isUnsure('Cold?'), $w->isUnsure('A cold')])->toBe([true, true, false])
        ->and(CodeWords::same(CodeWords::root('diabetic'), CodeWords::root('diabetes')))->toBeTrue()->and(CodeWords::same(CodeWords::root('ear'), CodeWords::root('early')))->toBeFalse();
});

it('shows lines with the same words, never one that the note denies, and asks for what is missing', function (): void {
    ($this->setUp)();
    expect(($this->shown)(($this->wrote)('Dry cough for a week, no fever')))->toBe(['QX2.0']);
    $g = ($this->hints)(($this->wrote)('Pain in the ears, maybe an infection'))->assertJsonPath('unsure', true)->json('groups.0');
    expect($g['open'])->toBeTrue()->and($g['because'])->toBe(['pain', 'ears'])->and(array_column($g['options'], 'code'))->toBe(['QX1.1', 'QX1.2'])->and($g['options'][0]['adds'])->toContain('left');
    // The short code cannot be used, so it is never shown.
    expect(($this->shown)(($this->wrote)('Something else entirely')))->toBe([]);
});

it('leaves out what the list says does not fit, and only then', function (): void {
    ($this->setUp)();
    $r = ($this->hints)($id = ($this->wrote)('Swelling'))->assertOk();
    expect(array_column($r->json('groups.0.options'), 'code'))->toBe(['QX3.2'])->and($r->json('left'))->toEqual(['sex' => 1, 'age' => 1, 'day' => 1]);
    // Chosen all the same: somebody has to look, nothing is blocked.
    ($this->take)($id, ['QX3.1', 'QX3.4'])->assertSessionHas('message.kind', 'done');
    expect(($this->keys)($id))->toContain('code_sex')->toContain('code_day')->not->toContain('code_age');
    // Chosen before is no reason to show it again: the list still says that it does not fit.
    $this->travel(1)->minutes();
    expect(($this->hints)(($this->wrote)('Swelling'))->json('mine'))->toBe([]);
    ($this->teach)(['words' => 'Swelling', 'codes' => ['QX3.1']])->assertSessionHas('message.kind', 'done');
    expect(($this->hints)($id)->json('examples'))->toBe([]);
});

it('is only for the person who treated', function (): void {
    ($this->setUp)();
    $id = ($this->wrote)('Dry cough');

    foreach ([CH_OTHER, CH_NURSE, CH_DESK, CH_CLERK, CH_OWNER] as $who) {
        ($this->hints)($id, $who)->assertForbidden();
    }

});

it('remembers what this doctor chose for the same words, not the words of a closed note', function (): void {
    ($this->setUp)();
    ($this->take)(($this->wrote)('Tummy ache after eating'), ['QX4.0'])->assertSessionHas('message.kind', 'done');
    $c = ($this->in)(fn (): CodeChoice => CodeChoice::query()->sole());
    expect([$c->kind, $c->offered, $c->taken, $c->own])->toBe(['first', 0, 0, 1]);
    // The next patient, nearly the same words. The newest note of the day counts.
    $this->travel(1)->minutes();
    $id = ($this->wrote)('Ache of the tummy after eating a lot');
    expect(($this->hints)($id)->json('mine.0'))->toMatchArray(['times' => 1])->and(($this->hints)($id)->json('mine.0.codes.0.code'))->toBe('QX4.0');
    $this->travel(1)->minutes();
    ($this->take)(($this->wrote)('Secret words here', closed: true), ['QX4.0']);
    $last = ($this->in)(fn (): array => CodeChoice::query()->orderByDesc('id')->firstOrFail()->about);
    expect($last['words'])->toBe([])
        // Another centre, or none: nothing. What stands in the table cannot be read without the key.
        ->and(DB::table('code_choices')->count())->toBe(0);
    ($this->in)(fn () => expect((string) DB::table('code_choices')->value('about'))->not->toContain('QX4')->not->toContain('tummy'));
});

it('counts what was taken, refused, changed and sent back, each for whom it is meant', function (): void {
    ($this->setUp)();
    $id = ($this->wrote)('Pain in the ear');
    ($this->take)($id, ['QX1.1'], ['refused' => ['QX1.2' => 'not_this', 'ZZ9.9' => 'not_this']]);
    ($this->as)(CH_CLERK)->post("/centre/claims/{$id}/ask", ['words' => 'Left or right?']);
    ($this->take)($id, ['QX1.2'], ['why' => 'wrong_illness']);
    // The same once more is no change.
    ($this->take)($id, ['QX1.2']);
    expect(($this->in)(fn (): array => CodeChoice::query()->orderBy('id')->get()->map(fn (CodeChoice $c): array => [$c->kind, $c->taken, $c->refused, $c->why])->all()))->toBe([['first', 1, ['not_this' => 1], null], ['asked', 1, [], 'wrong_illness']]);
    $keys = ($this->keys)($id);
    ($this->as)(CH_CLERK)->post("/centre/claims/{$id}/ready", ['looked' => $keys])->assertSessionHas('message.kind', 'done');
    ($this->as)(CH_CLERK)->post("/centre/claims/{$id}/given", ['way' => 'site', 'on' => '2027-09-06', 'reference' => ''])->assertSessionHas('message.kind', 'done');
    ($this->as)(CH_CLERK)->post("/centre/claims/{$id}/back", ['words' => 'Wrong side', 'theirs' => true, 'code' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): array => CodeReturn::query()->orderBy('id')->get()->map(fn (CodeReturn $r): array => [$r->source, $r->person_id])->all()))->toBe([['asked', $this->ids[CH_DOCTOR]], ['back', $this->ids[CH_DOCTOR]]]);
    $page = fn (string $who): array => ($this->as)($who)->get('/centre/claims/learning')->assertOk()->viewData('page')['props']['page'];
    expect($page(CH_OWNER)['numbers'])->toBe(['confirmed' => 1, 'helped' => 1, 'taken' => 1, 'changed' => 1, 'asked' => 1, 'back' => 1])->and($page(CH_OWNER)['people'][0]['name'])->toBe('Dr Bongi')
        ->and($page(CH_DOCTOR))->toMatchArray(['all' => false, 'people' => null])->and($page(CH_OTHER)['numbers']['confirmed'])->toBe(0);
    ($this->as)(CH_CLERK)->get('/centre/claims/learning')->assertForbidden();
    ($this->in)(fn () => DB::table('code_choices')->update(['taken' => 9]));
})->throws(QueryException::class, 'permission denied');

it('teaches with an example that a doctor signs', function (): void {
    ($this->setUp)();
    ($this->teach)([], CH_NURSE)->assertForbidden();
    ($this->teach)(['made_up' => false])->assertSessionHasErrors('made_up');
    ($this->teach)(['codes' => ['QX1']])->assertSessionHas('message.kind', 'stopped');
    ($this->teach)(['words' => 'the and of with'])->assertSessionHas('message.kind', 'stopped');
    ($this->teach)()->assertSessionHas('message.kind', 'done');
    expect(($this->hints)(($this->wrote)('Pain in the left ear'))->json('examples'))->toBe([])->and(($this->hints)(($this->wrote)('Painful left ear since Monday'))->json('examples.0'))->toMatchArray(['why' => 'Say which side', 'by' => 'Dr Bongi']);
    $id = ($this->in)(fn (): string => CodeExample::query()->sole()->id);
    ($this->as)(CH_OTHER)->post("/centre/claims/learning/examples/{$id}/stop")->assertSessionHas('message.kind', 'done');
    expect(($this->as)(CH_DOCTOR)->get('/centre/claims/learning')->viewData('page')['props']['page']['examples'])->toBe([]);
});

it('is not there without the switch, and codes are confirmed as before', function (): void {
    ($this->setUp)();
    $id = ($this->wrote)('Dry cough');
    Update::query()->where('key', 'code-hints')->delete();
    app()->forgetScopedInstances();
    ($this->hints)($id)->assertNotFound();
    ($this->as)(CH_DOCTOR)->get('/centre/claims/learning')->assertNotFound();
    ($this->as)(CH_DOCTOR)->get("/centre/claims/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('claim.hints', false)->where('claim.learns', false));
    ($this->take)($id, ['QX3.1'])->assertSessionHas('message.kind', 'done');
    expect(($this->keys)($id))->not->toContain('code_sex')->and(($this->in)(fn (): int => CodeChoice::query()->count()))->toBe(0);
});
