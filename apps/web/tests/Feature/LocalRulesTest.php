<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\CountryKit;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\LocalRules\LocalPaper;
use App\LocalRules\RegisterLook;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Scripts\Prescriber;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Support\Facades\DB;

const LR_OWNER = '0821950001';
const LR_DOCTOR = '0821950002';
const LR_NURSE = '0821950003';
const LR_DESK = '0821950004';
const LR_HQ = '0820000001';
const LR_LAND = '0820000002';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-04 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', LR_OWNER);

    foreach (['country-rules', CountryKit::UPDATE] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    HqMember::query()->where('role', 'hq-super-admin')->exists() || hqMember('hq-super-admin', LR_HQ);
    hqMember('hq-country-manager', LR_LAND);
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[LR_DOCTOR, 'Themba', 'doctor-and-solo-gp'], [LR_NURSE, 'Grace', 'nurse'], [LR_DESK, 'Bella', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->ids = StaffMember::query()->get()->pluck('id', 'name');
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Zanele', 'Dube', '1991-04-17', 'female', 'none', null, '0821234567', 'cash', null, 'yes'), [], 40, $owner)->id;
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->hq = fn (string $path, array $said = [], string $by = LR_HQ) => at($this, $by)->from('/hq/countries/ZA/forms')->post("/hq/countries/ZA/forms{$path}", $said);
    $this->forms = fn (string $by = LR_HQ): array => at($this, $by)->get('/hq/countries/ZA/forms')->assertOk()->viewData('page')['props']['page'];
    $this->form = ['title' => 'Paper for a trip', 'who' => 'doctor', 'source' => 'Made up for this test', 'fields' => [['label' => 'Day of the trip', 'kind' => 'date', 'must' => true, 'options' => ''], ['label' => 'How?', 'kind' => 'choice', 'must' => true, 'options' => 'Bus, Train'], ['label' => 'Seen today', 'kind' => 'tick', 'must' => true, 'options' => ''], ['label' => 'Weight', 'kind' => 'number', 'must' => false, 'options' => '']]];
    $this->read = fn (string $id, string $by = LR_LAND) => ($this->hq)("/{$id}/check", ['expert' => 'Made-up Person', 'is' => 'Nurse in a clinic', 'on' => '2027-10-01'], $by);
    $this->used = function (array $more = []): string {
        ($this->hq)('', [...$this->form, ...$more])->assertSessionHasNoErrors();
        $id = ($this->forms)()['forms'][0]['id'];
        ($this->read)($id)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->sign = fn (string $form, array $answers, string $by = LR_DOCTOR, ?string $key = null) => at($this, $by, $this->centre)->from('/centre')->post("/centre/patients/{$this->patient}/local-papers", ['form' => $form, 'answers' => $answers, 'key' => $key ?? ($this->key)()]);
    $this->good = ['f0' => '2027-10-12', 'f1' => 'Train', 'f2' => true, 'f3' => '71,5'];
    $this->look = fn (string $who, array $said = [], string $by = LR_OWNER) => at($this, $by, $this->centre)->from('/centre/local-rules')->post("/centre/local-rules/people/{$this->ids[$who]}", ['result' => 'yes', 'number' => 'MP 0123456', 'how' => 'Page of the council', 'words' => null, 'on' => '2027-10-04', 'until' => '2028-03-31', ...$said]);
    $this->page = fn (string $by = LR_OWNER): array => at($this, $by, $this->centre)->get('/centre/local-rules')->assertOk()->viewData('page')['props']['page'];
    $this->state = fn (string $who): string => collect(($this->page)()['people'])->firstWhere('name', $who)['state'];
});

it('shows a paper to centres only after somebody of the country has read it, typed by a second person of HQ', function (): void {
    ($this->hq)('', [...$this->form, 'source' => ''])->assertSessionHasErrors('source');
    ($this->hq)('', [...$this->form, 'fields' => [['label' => 'How?', 'kind' => 'choice', 'must' => true, 'options' => 'Bus']]])->assertSessionHasErrors('fields.0.options');
    ($this->hq)('', $this->form)->assertSessionHas('message.kind', 'done');
    $id = ($this->forms)()['forms'][0]['id'];
    expect(($this->page)()['forms'])->toBe([]);
    ($this->read)($id, LR_HQ)->assertSessionHas('message.kind', 'stopped');
    ($this->hq)("/{$id}/check", ['expert' => '', 'is' => '', 'on' => '2028-01-01'], LR_LAND)->assertSessionHasErrors(['expert', 'is', 'on']);
    ($this->read)($id);
    expect(($this->page)()['forms'][0])->toMatchArray(['title' => 'Paper for a trip', 'expert' => 'Nurse in a clinic']);

    // A new version takes the place only when it is read too.
    ($this->hq)('', [...$this->form, 'title' => 'Paper for a trip, new', 'replaces' => $id]);
    expect(array_column(($this->page)()['forms'], 'title'))->toBe(['Paper for a trip']);
    ($this->read)(collect(($this->forms)()['forms'])->firstWhere('state', 'waits')['id']);
    expect(array_column(($this->page)()['forms'], 'title'))->toBe(['Paper for a trip, new']);
});

it('signs a paper once, with every answer that is needed, and keeps it as it was', function (): void {
    $form = ($this->used)();
    ($this->sign)($form, ['f0' => '2027-13-45', 'f1' => 'Ship', 'f2' => false, 'f3' => 'much'])->assertSessionHasErrors(['answers.f0', 'answers.f1', 'answers.f2', 'answers.f3']);
    ($this->sign)($form, $this->good, LR_NURSE)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)($form, $this->good, LR_DESK)->assertForbidden();
    ($this->look)('Themba');
    $key = ($this->key)();
    ($this->sign)($form, $this->good, LR_DOCTOR, $key)->assertRedirect("/centre/local-papers/{$key}");
    ($this->sign)($form, $this->good, LR_DOCTOR, $key);
    expect(($this->in)(fn (): int => LocalPaper::query()->count()))->toBe(1);
    ($this->hq)("/{$form}/off");
    $paper = at($this, LR_DOCTOR, $this->centre)->get("/centre/local-papers/{$key}")->assertOk()->viewData('page')['props']['paper'];
    expect($paper['body'])->toMatchArray(['title' => 'Paper for a trip', 'signer' => 'Themba', 'register' => 'MP 0123456'])->and($paper['body']['patient']['name'])->toBe('Zanele Dube')->and($paper['body']['fields'][2])->toBe(['label' => 'Seen today', 'kind' => 'tick', 'value' => 'Yes']);
    ($this->sign)($form, $this->good)->assertSessionHas('message.kind', 'stopped');
    // Nothing readable stands in the table.
    expect((string) ($this->in)(fn () => DB::table('local_papers')->value('body')))->not->toContain('Zanele', 'Train');
});

it('takes a paper back with a reason, and never changes it', function (): void {
    ($this->sign)(($this->used)(['who' => 'care']), $this->good, LR_NURSE, $key = ($this->key)());
    $back = fn (string $why, string $by) => at($this, $by, $this->centre)->from('/centre')->post("/centre/local-papers/{$key}/back", ['words' => $why]);
    $back('', LR_NURSE)->assertSessionHasErrors('words');
    $back('The wrong day', LR_NURSE)->assertSessionHas('message.kind', 'done');
    $back('Again', LR_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    expect(at($this, LR_NURSE, $this->centre)->get("/centre/local-papers/{$key}")->viewData('page')['props']['paper']['back']['why'])->toBe('The wrong day');

    foreach (["update local_papers set body = 'x'", 'delete from local_papers', 'delete from register_looks', "update country_forms set title = 'x'"] as $sql) {
        expect(fn () => ($this->in)(fn () => DB::statement($sql)))->toThrow(PDOException::class);
    }
});

it('keeps who has looked up which number, and says when somebody has to look again', function (): void {
    expect(($this->state)('Themba'))->toBe('missing')->and(collect(($this->page)()['people'])->pluck('name'))->not->toContain('Bella');
    ($this->look)('Themba', ['number' => '12'])->assertSessionHasErrors('number');
    ($this->look)('Themba', ['on' => '2027-10-05'])->assertSessionHasErrors('on');
    ($this->look)('Themba', ['result' => 'limits'])->assertSessionHasErrors('words');
    ($this->look)('Themba');
    expect(($this->state)('Themba'))->toBe('ok');
    $this->travelTo(new DateTimeImmutable('2028-02-15 09:00', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->state)('Themba'))->toBe('soon');
    $this->travelTo(new DateTimeImmutable('2028-04-01 09:00', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->state)('Themba'))->toBe('over');
    ($this->look)('Themba', ['on' => '2028-04-01', 'until' => null]);
    // The doctor types another number for prescriptions: then the look of before does not count.
    ($this->in)(fn () => Prescriber::create(['staff_member_id' => $this->ids['Themba'], 'details' => ['qualification' => 'MBChB', 'registration' => 'mp0123456', 'practice' => '', 'credential' => '']]));
    expect(($this->state)('Themba'))->toBe('ok');
    ($this->in)(fn () => Prescriber::query()->sole()->update(['details' => ['qualification' => 'MBChB', 'registration' => 'MP 0999999', 'practice' => '', 'credential' => '']]));
    expect(($this->state)('Themba'))->toBe('changed');
    ($this->look)('Grace', ['result' => 'no', 'words' => 'The name is not there', 'on' => '2028-04-01', 'until' => null])->assertSessionHas('message.kind', 'stopped');
    expect(($this->page)()['people'][0])->toMatchArray(['name' => 'Grace', 'state' => 'no']);
});

it('lets nobody look up the own number, and only the managers look', function (): void {
    ($this->in)(fn () => StaffMember::query()->whereKey($this->ids['Themba'])->update(['roles' => json_encode(['doctor-and-solo-gp', 'practice-manager'])]));
    ($this->look)('Themba', [], LR_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->look)('Themba', [], LR_NURSE)->assertForbidden();
    expect(($this->in)(fn (): int => RegisterLook::query()->count()))->toBe(0)->and(($this->page)(LR_NURSE)['people'])->toBeNull();
});

it('lets a doctor who works alone write down the own number, and says so', function (): void {
    ($this->in)(fn () => StaffMember::query()->whereKey($this->ids['Themba'])->update(['roles' => json_encode(['doctor-and-solo-gp', 'centre-owner'])]));
    ($this->look)('Themba', [], LR_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->in)(fn () => StaffMember::query()->whereKeyNot($this->ids['Themba'])->update(['status' => 'ended']));
    ($this->look)('Themba', [], LR_DOCTOR)->assertSessionHas('message.kind', 'done');
    expect(($this->page)(LR_DOCTOR)['people'][0]['last']['alone'])->toBeTrue();
});

it('chooses one first practice, and opens nothing by it', function (): void {
    ($this->hq)('/pilot', ['centre' => $this->centre->id])->assertSessionHas('message.kind', 'done');
    ($this->hq)('/pilot', ['centre' => openCentre('Other', '0821950009')->id])->assertSessionHas('message.kind', 'stopped');
    expect(($this->page)()['pilot'])->toBe(['visit' => null, 'visits' => 0, 'care' => null, 'next' => null])->and(($this->page)()['shut'])->toBe([]);
    $others = at($this, LR_HQ)->get('/hq/hospitals')->viewData('page')['props']['board']['others'];
    expect(array_column($others, 'name'))->toBe(['Hillside']);
    $boss = HqMember::query()->where('role', 'hq-super-admin')->firstOrFail();
    at($this, LR_HQ)->post("/hq/hospitals/{$this->centre->id}/care", ['who' => $boss->id]);
    expect(($this->page)()['pilot']['care'])->toBe($boss->name);
    ($this->hq)('/pilot', ['centre' => null]);
    expect(($this->page)()['pilot'])->toBeNull();
});

it('uses the council of the made-up country, and says what is closed there', function (): void {
    DB::table('centres')->where('id', $this->centre->id)->update(['country' => 'XT']);
    $this->centre->refresh();
    ($this->look)('Themba')->assertSessionHasErrors('number');
    ($this->look)('Themba', ['number' => 'TL 1234'])->assertSessionHasNoErrors();
    expect(($this->page)()['council']['name'])->toBe('Council of Testland')->and(($this->page)()['shut'])->toContain('Prescriptions', 'Store');
});

it('is closed without the function, and for others of HQ', function (): void {
    hqMember('hq-support', '0820000003');
    at($this, '0820000003')->get('/hq/countries/ZA/forms')->assertForbidden();
    at($this, LR_DESK, $this->centre)->get('/centre/local-rules')->assertForbidden();
    Update::query()->where('key', 'country-rules')->delete();
    at($this, LR_OWNER, $this->centre)->get('/centre/local-rules')->assertNotFound();
    at($this, LR_DOCTOR, $this->centre)->get("/centre/patients/{$this->patient}/local-papers")->assertNotFound();
});
