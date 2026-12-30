<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Claims\ClaimRules;
use App\Identity\Phone;
use App\Patients\PatientDeath;
use App\Proof\ClaimAsk;
use App\Proof\ClaimProof;
use App\StayClaims\StayCode;
use App\StayFinal\StayFinal;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreCase;
use App\TheatreStock\TheatreUse;
use App\Updates\Update;
use App\Wards\StayItem;
use Illuminate\Support\Facades\DB;

const SC_OWNER = '0821981001';
const SC_CASE = '0821981002';
const SC_CLERK = '0821981003';
const SC_NURSE = '0821981004';
const SC_SURGEON = '0821981005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 11:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => SC_OWNER, '--beds' => '', '--coming' => '', '--operations' => SC_SURGEON, '--theatre' => true, '--theatre-stock' => '', '--stay-bill' => '', '--claims' => SC_CLERK, '--stay-claims' => true])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        app(Team::class)->invite(Phone::from(SC_CASE), 'Cora', ['case-manager'], $owner);
        app(Team::class)->invite(Phone::from(SC_NURSE), 'Dora', ['ward-nurse'], $owner);
        StaffMember::query()->update(['status' => 'active']);
        $people = StaffMember::query()->get();
        [$this->surgeon, $this->nurse] = [$people->firstOrFail('name', 'Dr Palesa Moloi')->id, $people->firstOrFail('name', 'Dora')->id];
        $all = Claim::query()->whereIn('bill_id', StayFinal::query()->whereNotNull('bill_id')->select('bill_id'))->with('bill')->get();
        $of = fn (string $name): string => $all->firstOrFail(fn (Claim $c): bool => $c->bill->details['patient'] === $name)->id;
        [$this->farai, $this->maria, $this->elise, $this->sipho] = [$of('Farai Moyo'), $of('Maria Santos'), $of('Elise Kruger'), $of('Sipho Dube')];
    });
    $this->as = fn (string $who) => at($this, $who, $this->centre)->from('/centre/stay-claims');
    $this->file = fn (string $id, string $who = SC_CASE): array => ($this->as)($who)->get("/centre/stay-claims/{$id}")->assertOk()->viewData('page')['props']['file'];
    $this->keys = fn (string $id): array => array_values(array_unique(array_column(($this->file)($id)['problems'], 'key')));
    $this->one = fn (string $id): Claim => ($this->in)(fn (): Claim => Claim::query()->findOrFail($id));
    $this->doctor = fn (string $id, ?string $who = null, string $by = SC_CASE) => ($this->as)($by)->post("/centre/stay-claims/{$id}/doctor", ['doctor' => $who ?? $this->surgeon]);
    $this->codes = fn (string $id, string $by = SC_SURGEON) => ($this->as)($by)->put("/centre/claims/{$id}/codes", ['codes' => [['code' => 'QX1.0', 'words' => 'Demo: cough, dry']]]);
});

it('compares the stay with the yes, the operation and the bill', function (): void {
    $f = ($this->file)($this->farai);
    expect($f['time'])->toMatchArray(['until' => '2027-09-17', 'left' => '2027-09-19', 'number' => 'DEMO-Y1', 'typed' => 'DEMO-Y1'])
        ->and(($this->keys)($this->farai))->toContain('stay_doctor', 'stay_days', 'stay_vendor', 'stay_unbilled', 'no_codes')->not->toContain('no_person', 'no_visit', 'stay_note', 'stay_code', 'stay_yes')
        ->and(collect($f['problems'])->firstWhere('key', 'stay_days')['about'])->toBe('yes until 17 Sep 2027, went home on 19 Sep 2027')
        ->and($f['papers'])->toMatchArray(['implants' => ['state' => 'there', 'have' => 3, 'all' => 3], 'opnote' => ['state' => 'there', 'have' => 1, 'all' => 1], 'home' => ['state' => 'missing', 'have' => 0, 'all' => 1]])
        ->and(($this->keys)($this->maria))->toContain('stay_yes', 'stay_note')->not->toContain('stay_days', 'stay_doctor');
    // Something was used and written down after the bill.
    expect(($this->in)(fn (): int => TheatreUse::query()->whereIn('case_id', TheatreCase::query()->where('patient_id', Claim::query()->findOrFail($this->farai)->patient_id)->select('id'))->where('amount', 4)->update(['undone_at' => now(), 'undone_by' => $this->surgeon])))->toBe(1);
    expect(($this->keys)($this->farai))->toContain('stay_changed');
});

it('counts the days to send it from the last day of the stay', function (): void {
    $claim = ($this->one)($this->farai);
    $until = ($this->in)(fn (): string => app(ClaimRules::class)->until('2027-09-19'));
    expect([$claim->day, $claim->until])->toBe(['2027-09-19', $until]);
});

it('lets only a doctor answer for the codes, and asks again when the doctor changes', function (): void {
    ($this->doctor)($this->farai, $this->nurse)->assertSessionHasErrors('doctor');
    ($this->doctor)($this->farai, by: SC_NURSE)->assertForbidden();
    ($this->codes)($this->farai)->assertForbidden();
    ($this->doctor)($this->farai)->assertSessionHas('message.kind', 'done');
    // The case manager and the clerk do not confirm.
    ($this->codes)($this->farai, SC_CASE)->assertForbidden();
    ($this->codes)($this->farai, SC_CLERK)->assertSessionHas('message.kind', 'stopped');
    ($this->codes)($this->farai)->assertSessionHas('message.kind', 'done');
    expect(($this->one)($this->farai)->confirmed_at)->not->toBeNull();
    $other = ($this->in)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->id !== $this->surgeon && in_array('doctor-and-solo-gp', $m->roles, true))->id);
    ($this->doctor)($this->farai, $other);
    expect(($this->in)(fn (): array => Claim::query()->findOrFail($this->farai)->only(['person_id', 'confirmed_at', 'codes'])))->toBe(['person_id' => $other, 'confirmed_at' => null, 'codes' => null]);
    // Sent is sent.
    ($this->doctor)($this->sipho)->assertSessionHas('message.kind', 'stopped');
});

it('finishes the claim of a stay with own codes and the name of the doctor', function (): void {
    ($this->doctor)($this->farai);
    ($this->codes)($this->farai);
    $stop = ($this->in)(fn (): string => StayItem::query()->get()->firstOrFail('name', 'Night in Ward A')->id);
    ($this->as)(SC_CASE)->put("/centre/stay-claims/codes/{$stop}", ['code' => 'X1'])->assertForbidden();
    ($this->as)(SC_CLERK)->put("/centre/stay-claims/codes/{$stop}", ['code' => ''])->assertSessionHas('message.kind', 'done');
    $all = ($this->in)(fn (): array => array_keys(array_filter(app(ClaimRules::class)->problems, fn (array $p): bool => ! $p['stop'])));
    $ready = fn () => ($this->as)(SC_CLERK)->post("/centre/claims/{$this->farai}/ready", ['looked' => $all]);
    $ready()->assertSessionHas('message.text', 'Not finished yet: A line of the stay has no code.');
    ($this->as)(SC_CLERK)->put("/centre/stay-claims/codes/{$stop}", ['code' => 'a b'])->assertSessionHasErrors('code');
    ($this->as)(SC_CLERK)->put("/centre/stay-claims/codes/{$stop}", ['code' => 'night-1']);
    $ready()->assertSessionHas('message.kind', 'done');
    $packet = ($this->in)(fn (): ?array => Claim::query()->findOrFail($this->farai)->packet);
    expect($packet['person'])->toBe(['name' => 'Dr Palesa Moloi', 'practice' => '7654322', 'registration' => 'MP 0000002'])->and(collect($packet['lines'])->firstWhere('name', 'Night in Ward A')['code'])->toBe('NIGHT-1')->and($packet['auth'])->toBe('DEMO-Y1');
});

it('takes the number of the yes over only when it is another one', function (): void {
    ($this->as)(SC_CLERK)->put("/centre/claims/{$this->farai}/extra", ['auth' => 'WRONG', 'authUntil' => null, 'referral' => 'Dr Who sent this person']);
    expect(($this->keys)($this->farai))->toContain('stay_number');
    ($this->as)(SC_CASE)->post("/centre/stay-claims/{$this->farai}/number")->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): ?array => Claim::query()->findOrFail($this->farai)->extra))->toMatchArray(['auth' => 'DEMO-Y1', 'referral' => 'Dr Who sent this person'])->and(($this->keys)($this->farai))->not->toContain('stay_number');
    ($this->as)(SC_CASE)->post("/centre/stay-claims/{$this->maria}/number")->assertSessionHas('message.kind', 'stopped');
});

it('shows which part of the stay is not paid, in their words', function (): void {
    $answer = ($this->file)($this->elise)['answer'];
    $parts = array_column($answer['parts'], null, 'part');
    expect($answer['kind'])->toBe('less')->and($parts['nights']['asked'])->toBe($parts['nights']['paid'])->and($parts['implants']['paid'])->toBeLessThan($parts['implants']['asked'])->and($parts['theatre']['asked'])->toBeGreaterThan(0)
        ->and($answer['short'])->toHaveCount(1)->and($answer['short'][0]['words'])->toContain('batch numbers')
        ->and(array_sum(array_column($answer['parts'], 'asked')))->toBe(($this->in)(fn (): int => Bill::query()->findOrFail(Claim::query()->findOrFail($this->elise)->bill_id)->total_cents));
    $board = ($this->as)(SC_CASE)->get('/centre/stay-claims')->assertOk()->viewData('page')['props']['board'];
    expect($board['rows'])->toHaveCount(4)->and(array_column($board['parts'], 'part'))->toBe(['nights', 'theatre', 'implants', 'other'])->and($board['codes'])->toBe(1);
});

it('makes papers from what is signed, and gives them only after the doctor and the patient', function (): void {
    ($this->as)(SC_CLERK)->post("/centre/claims/{$this->elise}/proof", ['day' => '2027-09-20', 'until' => '2027-10-01', 'words' => 'Batch numbers, please', 'kinds' => ['stay', 'implants', 'opnote', 'home']])->assertSessionHas('message.kind', 'done');
    // Read here, because the body opens only inside the centre.
    $paper = fn (string $kind): object => ($this->in)(fn (): object => (object) ClaimProof::query()->where('kind', $kind)->whereIn('ask_id', ClaimAsk::query()->where('claim_id', $this->elise)->select('id'))->sole()->only(['id', 'ask_id', 'state', 'body']));
    $draft = fn (string $of): ?array => ((array) ($this->as)(SC_SURGEON)->get("/centre/claims/{$this->elise}/proof")->viewData('page')['props']['page']['drafts'])[$of] ?? null;
    // The draft is opened first: at() changes who is signed in.
    $release = function (string $kind, array $more = [], string $by = SC_SURGEON) use ($draft, $paper) {
        $seen = $draft($more['source'] ?? $kind)['seen'] ?? null;

        return ($this->as)($by)->post("/centre/claims/papers/{$paper($kind)->id}/release", ['looked' => true, 'seen' => $seen ?: null, ...$more]);
    };
    // The days say no ward: a name of a ward can tell what illness it was.
    expect($paper('stay')->state)->toBe('ready')->and($paper('stay')->body['stay'])->toMatchArray(['nights' => 6, 'yes' => 'DEMO-Y3'])->and(json_encode($paper('stay')->body))->not->toContain('Ward');
    $release('implants', by: SC_CLERK)->assertForbidden();
    // Only what was read, and only as it is now.
    $release('implants', ['seen' => null])->assertSessionHas('message.text', 'This paper has changed, or you have not read it yet. Read it again, then release it.');
    $release('implants', ['seen' => str_repeat('a', 64)])->assertSessionHas('message.kind', 'stopped');
    expect(($this->as)(SC_CLERK)->get("/centre/claims/{$this->elise}/proof")->viewData('page')['props']['page']['drafts'])->toEqual((object) []);
    $release('implants')->assertSessionHas('message.kind', 'done');
    expect($paper('implants')->body['implants'][0])->toMatchArray(['batch' => 'PL-70', 'amount' => 1])->and($paper('implants')->body['implants'][0]['serial'])->toStartWith('EX5');
    $release('opnote')->assertSessionHas('message.kind', 'stopped');
    // The note of somebody else's operation.
    $foreign = ($this->in)(fn (): string => TheatreCase::query()->where('patient_id', Claim::query()->findOrFail($this->sipho)->patient_id)->sole()->id);
    $release('opnote', ['source' => $foreign])->assertSessionHas('message.kind', 'stopped');
    $own = ($this->in)(fn (): string => TheatreCase::query()->where('patient_id', Claim::query()->findOrFail($this->elise)->patient_id)->sole()->id);
    $release('opnote', ['source' => $own])->assertSessionHas('message.kind', 'done');
    expect($paper('opnote')->body['signer'])->toBe('Dr Palesa Moloi')->and(array_column($paper('opnote')->body['parts'], 'title'))->toContain('What was done');
    $release('home')->assertSessionHas('message.text', 'There is no signed report for this stay.');
    ($this->as)(SC_SURGEON)->post("/centre/claims/papers/{$paper('home')->id}/refuse", ['why' => 'not_there']);
    $ask = $paper('stay')->ask_id;
    ($this->as)(SC_CLERK)->post("/centre/claims/asks/{$ask}/give", ['way' => 'paper', 'on' => '2027-09-20'])->assertSessionHas('message.text', 'The patient has not said yes yet.');
    // Somebody who has died cannot say yes, and nobody at the desk can say it instead.
    $dead = ($this->in)(fn (): PatientDeath => PatientDeath::create(['patient_id' => Claim::query()->findOrFail($this->elise)->patient_id, 'body' => ['day' => null, 'told' => 'x'], 'staff_id' => $this->surgeon]));
    ($this->as)(SC_CLERK)->post("/centre/claims/asks/{$ask}/agree", ['yes' => true, 'way' => 'paper', 'read' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->in)(fn () => PatientDeath::query()->whereKey($dead->id)->update(['off_at' => now()]));
    ($this->as)(SC_CLERK)->post("/centre/claims/asks/{$ask}/agree", ['yes' => true, 'way' => 'paper', 'read' => true])->assertSessionHas('message.kind', 'done');
    ($this->as)(SC_CLERK)->post("/centre/claims/asks/{$ask}/give", ['way' => 'paper', 'on' => '2027-09-20'])->assertSessionHas('message.kind', 'done');
    // An ordinary claim has no paper of a stay.
    $plain = ($this->in)(fn (): string => Claim::query()->where('state', 'given')->whereNotIn('bill_id', StayFinal::query()->whereNotNull('bill_id')->select('bill_id'))->firstOrFail()->id);
    ($this->as)(SC_CLERK)->post("/centre/claims/{$plain}/proof", ['day' => '2027-09-20', 'until' => '2027-10-01', 'words' => 'Batch numbers', 'kinds' => ['implants']])->assertSessionHas('message.kind', 'stopped');
});

it('shows a case manager no code, no words of a note and nothing of another kind of claim', function (): void {
    ($this->doctor)($this->farai);
    ($this->codes)($this->farai);
    $json = json_encode(($this->file)($this->farai));
    expect($json)->not->toContain('QX1.0')->not->toContain('operation at the leg')->not->toContain('at the bone');
    ($this->as)(SC_NURSE)->get('/centre/stay-claims')->assertForbidden();
    ($this->as)(SC_CASE)->get('/centre/claims')->assertForbidden();
    ($this->as)(SC_CASE)->get('/centre/stay-claims/codes')->assertForbidden();
    $plain = ($this->in)(fn (): string => Claim::query()->whereNotIn('bill_id', StayFinal::query()->whereNotNull('bill_id')->select('bill_id'))->firstOrFail()->id);
    ($this->as)(SC_CASE)->get("/centre/stay-claims/{$plain}")->assertNotFound();
});

it('goes back to the way before when it is turned off', function (): void {
    Update::query()->where('key', 'stay-claims')->delete();
    ($this->as)(SC_CASE)->get('/centre/stay-claims')->assertNotFound();
    $keys = array_column(($this->as)(SC_CLERK)->get("/centre/claims/{$this->farai}")->assertOk()->viewData('page')['props']['claim']['problems'], 'key');
    expect($keys)->toContain('no_person')->not->toContain('stay_doctor', 'stay_days');
});

it('keeps the codes of one centre away from another', function (): void {
    $other = openCentre('Other', '0821981009', 'hospital');
    $count = app(CentreContext::class)->run($other->id, fn (): int => DB::table('stay_codes')->count());
    expect($count)->toBe(0)->and(($this->in)(fn (): int => StayCode::query()->count()))->toBeGreaterThan(3)->and(app(ClaimDesk::class))->toBeInstanceOf(ClaimDesk::class);
});
