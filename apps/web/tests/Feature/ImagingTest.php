<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Imaging\DicomFile;
use App\Imaging\ImageFile;
use App\Imaging\ImageLine;
use App\Imaging\ImageOrder;
use App\Imaging\ImageRules;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const IM_OWNER = '0821501001';
const IM_DOCTOR = '0821501002';
const IM_RADIO = '0821501003';
const IM_DESK = '0821501004';
const IM_OTHER = '0821501005';
const IM_NURSE = '0821501006';

/**
 * A small file as a machine writes it.
 *
 * @param  array<string, array{string, string}>  $more
 */
function dicom(array $more = [], bool $named = true, string $syntax = '1.2.840.10008.1.2.1', int $wide = 4, int $high = 3): string
{
    $value = function (string $tag, string $vr, string $v, bool $named): string {
        $v .= strlen($v) % 2 === 1 ? ($vr === 'UI' ? "\0" : ' ') : '';
        $head = pack('vv', hexdec(substr($tag, 0, 4)), hexdec(substr($tag, 4)));

        return $head.(! $named ? pack('V', strlen($v)) : (in_array($vr, ['OW', 'OB', 'SQ'], true) ? "{$vr}\0\0".pack('V', strlen($v)) : $vr.pack('v', strlen($v)))).$v;
    };
    $all = [...['00080020' => ['DA', '20270607'], '00080060' => ['CS', 'DX'], '00100010' => ['PN', 'KHUMALO^LERATO'], '00100030' => ['DA', '19800415'], '0018115E' => ['DS', '0.62'], '00200062' => ['CS', 'L'], '00280002' => ['US', pack('v', 1)], '00280004' => ['CS', 'MONOCHROME2'],
        '00280010' => ['US', pack('v', $high)], '00280011' => ['US', pack('v', $wide)], '00280100' => ['US', pack('v', 16)], '00280103' => ['US', pack('v', 0)], '7FE00010' => ['OW', implode('', array_map(fn (int $n): string => pack('v', $n * 300), range(0, 11)))]], ...$more];
    ksort($all);
    $body = '';

    foreach ($all as $tag => [$vr, $v]) {
        $body .= $value((string) $tag, $vr, $v, $named);
    }

    return str_repeat("\0", 128).'DICM'.$value('00020010', 'UI', $syntax, true).$body;
}

beforeEach(function (): void {
    Storage::fake('local');
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-06-07 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', IM_OWNER, 'hospital');
    $this->turn = function (string $state = 'done'): void {
        Update::query()->updateOrCreate(['key' => 'imaging'], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/imaging');
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[IM_DOCTOR, 'Dr Naledi Dube', 'doctor-and-solo-gp'], [IM_RADIO, 'Thandi Radebe', 'radiographer-or-sonographer'], [IM_DESK, 'Peter Botha', 'receptionist'], [IM_NURSE, 'Zanele Moyo', 'nurse']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner)->update(['status' => 'active']);
        }

        $make = fn (string $first, string $born, string $sex): string => app(PatientBook::class)->register(new PatientDetails($first, 'Khumalo', $born, $sex, 'none', null, null, 'cash', null), [], 41, $owner)->id;
        $this->lerato = $make('Lerato', '1980-04-15', 'female');
        $this->sipho = $make('Sipho', '1975-01-20', 'male');
    });
    $this->machine = function (string $name = 'Room 1', string $kind = 'xray', array $more = []): string {
        ($this->as)(IM_RADIO)->post('/centre/imaging/setup/machines', ['name' => $name, 'kind' => $kind, 'from' => '08:00', 'until' => '17:00', 'dapUnit' => 'cGy·cm²', ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => DB::table('image_machines')->where('name', $name)->value('id'));
    };
    $this->exam = function (string $name, string $kind = 'xray', array $more = []): string {
        ($this->as)(IM_RADIO)->post('/centre/imaging/setup/exams', ['name' => $name, 'kind' => $kind, 'minutes' => 20, ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => DB::table('image_exams')->where('name', $name)->value('id'));
    };
    $this->props = fn (string $path, string $phone = IM_RADIO): array => ($this->as)($phone)->get($path)->assertOk()->viewData('page')['props'];
    $this->accept = function (string $phone = IM_RADIO) {
        $mark = ($this->props)('/centre/imaging/setup')['page']['mark'];

        return ($this->as)($phone)->post('/centre/imaging/setup/accept', ['mark' => $mark, 'registration' => 'DR 0012345', 'read' => true]);
    };
    $this->order = function (string $patient, string $exam, array $more = [], string $by = IM_DOCTOR): ImageOrder {
        ($this->as)($by)->post("/centre/imaging/patients/{$patient}", ['key' => (string) Str::uuid(), 'exam' => $exam, 'reason' => 'Pain since a fall', 'sure' => true, ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): ImageOrder => ImageOrder::query()->orderByDesc('number')->firstOrFail());
    };
    $this->step = fn (ImageOrder $o, string $step, array $said = [], string $by = IM_RADIO) => ($this->as)($by)->post("/centre/imaging/orders/{$o->id}/{$step}", $said);
    $this->plan = fn (ImageOrder $o, string $machine, string $at = '10:15', string $by = IM_RADIO) => ($this->step)($o, 'plan', ['machine' => $machine, 'at' => "2027-06-07 {$at}"], $by);
    $this->ask = fn (ImageOrder $o, array $answers = [], array $more = []) => ($this->step)($o, 'check', ['born' => '1980-04-15', 'way' => 'said', 'part' => true, 'answers' => $answers, ...$more]);
    $this->made = fn (ImageOrder $o, array $more = [], string $by = IM_RADIO) => ($this->step)($o, 'done', ['exposures' => 2, 'repeats' => 0, 'dose' => ['dap' => 6.2], 'held' => 'nobody', ...$more], $by);
    $this->now = fn (ImageOrder $o): ImageOrder => ($this->in)(fn (): ImageOrder => ImageOrder::query()->findOrFail($o->id));
    $this->words = fn (ImageOrder $o): array => ($this->in)(fn (): array => ImageLine::query()->where('order_id', $o->id)->orderBy('id')->get()->pluck('words')->all());
});

it('goes from the order to the register, with the dose in one unit', function (): void {
    $room = ($this->machine)();
    $chest = ($this->exam)('Chest');
    ($this->accept)()->assertSessionHas('message.kind', 'done');
    $o = ($this->order)($this->lerato, $chest);
    ($this->plan)($o, $room)->assertSessionHas('message.kind', 'done');
    ($this->step)($o, 'here', by: IM_DESK)->assertSessionHas('message.kind', 'done');
    // Not between knees and diaphragm: no question about pregnancy.
    expect(array_column(($this->props)("/centre/imaging/orders/{$o->id}")['order']['asks'], 'key'))->toBe(['before']);
    ($this->ask)($o, ['before' => 'yes'])->assertSessionHas('message.title', 'May go in');
    ($this->made)($o, ['exposures' => 3, 'repeats' => 1, 'why' => 'moved'])->assertSessionHas('message.kind', 'done');
    expect(($this->now)($o))->state->toBe('done')->dose->toBe(['dap' => 62])->exposures->toBe(3);

    $row = ($this->props)('/centre/imaging/register')['register']['rows'][0];
    expect($row)->toMatchArray(['patient' => 'Khumalo, Lerato', 'born' => '1980-04-15', 'sex' => 'female', 'reason' => 'Pain since a fall', 'exam' => 'Chest', 'asked' => 'Dr Naledi Dube', 'exposures' => 3, 'repeats' => 1, 'by' => 'Thandi Radebe']);
    $file = ($this->as)(IM_RADIO)->get('/centre/imaging/register/table?month=2027-06')->assertOk()->getContent();
    expect($file)->toContain('Khumalo, Lerato')->toContain('"62"')->and(($this->in)(fn () => DB::table('activities')->where('action', 'imaging.table')->count()))->toBe(1);
    ($this->as)(IM_DOCTOR)->get('/centre/imaging/register')->assertForbidden();
});

it('lets nobody in before a registered person has read exactly these questions', function (): void {
    $room = ($this->machine)();
    $chest = ($this->exam)('Chest');
    $o = ($this->order)($this->lerato, $chest);
    ($this->plan)($o, $room);
    ($this->ask)($o, ['before' => 'no'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->now)($o)->state)->toBe('plan');
    // The owner may set up machines, but cannot answer for the questions.
    ($this->accept)(IM_OWNER)->assertSessionHas('message.text', 'Only a radiographer or a radiologist can say yes to these questions.');
    ($this->accept)();
    ($this->ask)($o, ['before' => 'no'])->assertSessionHas('message.kind', 'done');
    // One more question of the centre: read again.
    ($this->as)(IM_OWNER)->post('/centre/imaging/setup/exams', ['id' => $chest, 'name' => 'Chest', 'kind' => 'xray', 'minutes' => 20, 'asks' => ['Do you get contrast today?']])->assertSessionHas('message.kind', 'done');
    expect(($this->props)('/centre/imaging')['board']['accepted'])->toBeFalse();
    ($this->ask)($o, ['before' => 'no', 'own0' => 'no'])->assertSessionHas('message.kind', 'stopped');
});

it('stops when she may be pregnant, also when she does not know, and a doctor decides', function (): void {
    $room = ($this->machine)();
    $hip = ($this->exam)('Hip', more: ['womb' => true]);
    ($this->accept)();
    $o = ($this->order)($this->lerato, $hip);
    ($this->plan)($o, $room);
    ($this->ask)($o, ['before' => 'no'])->assertSessionHasErrors('answers.pregnant');
    ($this->ask)($o, ['before' => 'no', 'pregnant' => 'unknown'])->assertSessionHas('message.title', 'Stop. A doctor decides');
    ($this->made)($o)->assertSessionHas('message.kind', 'stopped');
    expect(($this->now)($o)->state)->toBe('stop')->and(($this->props)('/centre/imaging', IM_DOCTOR)['imaging'])->toBe(1);
    // The radiographer cannot decide alone.
    ($this->step)($o, 'decide', ['go' => true, 'words' => 'It cannot wait'])->assertSessionHasErrors('phone');
    ($this->step)($o, 'decide', ['go' => true, 'words' => 'It cannot wait'], IM_NURSE)->assertForbidden();
    ($this->step)($o, 'decide', ['go' => true, 'words' => 'It cannot wait'], IM_DOCTOR)->assertSessionHas('message.kind', 'done');
    expect(($this->words)($o))->toContain('Decided to go on: It cannot wait. By Dr Naledi Dube');
    ($this->made)($o)->assertSessionHas('message.kind', 'done');

    // By phone, and no.
    $p = ($this->order)($this->lerato, $hip);
    ($this->plan)($p, $room, '11:00');
    ($this->ask)($p, ['before' => 'no', 'pregnant' => 'yes']);
    ($this->step)($p, 'decide', ['go' => false, 'words' => 'Ultrasound first', 'phone' => 'Dr Maseko'])->assertSessionHas('message.title', 'No picture is made');
    expect(($this->now)($p)->state)->toBe('off')->and(($this->in)(fn () => ImageOrder::query()->findOrFail($p->id)->problem))->toBe('Ultrasound first')->and(($this->words)($p))->toContain('Decided not to make it: Ultrasound first. By Dr Maseko, by phone');
});

it('asks about pregnancy by age, region and magnet, and never a man', function (): void {
    $rules = app(ImageRules::class);
    $asks = fn (string $kind, bool $womb, string $sex, int $age): bool => in_array('pregnant', array_column($rules->asks($kind, $womb, $sex, $age, []), 'key'), true);
    expect([$asks('xray', true, 'female', 10), $asks('xray', true, 'female', 11), $asks('ct', true, 'other', 55), $asks('xray', true, 'female', 56), $asks('xray', true, 'male', 30), $asks('xray', false, 'female', 30), $asks('mri', false, 'female', 30), $asks('sono', true, 'female', 30)])
        ->toBe([false, true, true, false, false, false, true, false]);
});

it('makes no picture of the wrong person', function (): void {
    $room = ($this->machine)();
    ($this->accept)();
    $o = ($this->order)($this->lerato, ($this->exam)('Chest'));
    ($this->plan)($o, $room);
    ($this->ask)($o, ['before' => 'no'], ['born' => '1980-04-16'])->assertSessionHas('message.title', 'This is not the birth date in the file');
    ($this->ask)($o, ['before' => 'no'], ['part' => false])->assertSessionHasErrors('part');
    expect(($this->now)($o)->state)->toBe('plan')->and(($this->words)($o))->toContain('The birth date did not fit. Nobody went in');
});

it('asks again after two hours, and at the magnet twice', function (): void {
    $mri = ($this->machine)('MRI', 'mri');
    ($this->accept)();
    $o = ($this->order)($this->lerato, ($this->exam)('Head', 'mri'));
    ($this->plan)($o, $mri);
    $no = array_fill_keys(['pregnant', 'heart', 'clip', 'device', 'metal', 'implant', 'patch'], 'no');
    ($this->ask)($o, [...$no, 'patch' => 'yes'])->assertSessionHas('message.kind', 'stopped');
    ($this->ask)($o, $no)->assertSessionHas('message.title', 'May go in');
    ($this->made)($o, ['dose' => []])->assertSessionHasErrors('door');
    $this->travel(121)->minutes();
    expect(($this->props)("/centre/imaging/orders/{$o->id}")['order']['old'])->toBeTrue();
    ($this->made)($o, ['door' => true, 'dose' => []])->assertSessionHas('message.text', 'The questions were asked more than 120 minutes ago. Ask them again.');
    ($this->ask)($o, $no);
    ($this->made)($o, ['door' => true, 'dose' => []])->assertSessionHas('message.kind', 'done');
    // No beam, so not in the register of radiation.
    expect(($this->now)($o)->exposures)->toBeNull()->and(($this->props)('/centre/imaging/register')['register']['rows'])->toBe([]);
});

it('gives a time to one person only, inside the list of the right machine', function (): void {
    $room = ($this->machine)();
    $sono = ($this->machine)('Sono', 'sono');
    $chest = ($this->exam)('Chest');
    [$a, $b] = [($this->order)($this->lerato, $chest), ($this->order)($this->sipho, $chest)];
    ($this->plan)($a, $sono)->assertSessionHas('message.kind', 'stopped');
    ($this->plan)($a, $room, '09:30')->assertSessionHasErrors('at');
    ($this->plan)($a, $room, '11:00', IM_DESK)->assertSessionHas('message.kind', 'done');
    ($this->plan)($b, $room, '11:15')->assertSessionHasErrors('at');
    ($this->plan)($b, $room, '11:20')->assertSessionHas('message.kind', 'done');
    ($this->step)($a, 'off', ['why' => 'Went home'], IM_DESK)->assertSessionHas('message.kind', 'done');
    ($this->plan)($b, $room, '11:00')->assertSessionHas('message.kind', 'done');
    ($this->plan)($b, $room, '12:00', IM_NURSE)->assertForbidden();
});

it('knows who may ask, and copies the name from a letter', function (): void {
    ($this->machine)();
    $chest = ($this->exam)('Chest');
    $knee = ($this->exam)('Knee', more: ['sided' => true]);
    $post = fn (string $by, array $more = [], ?string $exam = null) => ($this->as)($by)->post("/centre/imaging/patients/{$this->lerato}", ['key' => (string) Str::uuid(), 'exam' => $exam ?? $chest, 'reason' => 'Cough', ...$more]);
    $post(IM_NURSE)->assertForbidden();
    // A radiographer works from the list and opens no files.
    $post(IM_RADIO)->assertForbidden();
    $post(IM_DESK)->assertSessionHasErrors('from');
    $post(IM_DESK, ['from' => 'Dr Outside'])->assertSessionHasErrors('fromNumber');
    $post(IM_DESK, ['from' => 'Dr Outside', 'fromNumber' => 'MP0123456'])->assertSessionHas('message.kind', 'done');
    $post(IM_DOCTOR, exam: $knee)->assertSessionHasErrors('side');
    // Again within 30 days: a second look, and nothing is written yet.
    $post(IM_DOCTOR)->assertSessionHas('doubts')->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => ImageOrder::query()->count()))->toBe(1);
    $post(IM_DOCTOR, ['sure' => true])->assertSessionHas('message.kind', 'done');
});

it('lets a doctor make an ultrasound, but not an X-ray', function (): void {
    [$room, $sono] = [($this->machine)(), ($this->machine)('Sono', 'sono')];
    ($this->accept)();
    $x = ($this->order)($this->lerato, ($this->exam)('Chest'));
    ($this->plan)($x, $room);
    ($this->step)($x, 'check', ['born' => '1980-04-15', 'way' => 'said', 'part' => true, 'answers' => ['before' => 'no']], IM_DOCTOR)->assertSessionHas('message.text', 'Only a radiographer or a radiologist works with this machine.');
    $u = ($this->order)($this->lerato, ($this->exam)('Belly', 'sono'));
    ($this->plan)($u, $sono);
    ($this->step)($u, 'check', ['born' => '1980-04-15', 'way' => 'said', 'part' => true], IM_DOCTOR)->assertSessionHas('message.title', 'May go in');
    ($this->made)($u, ['dose' => []], IM_DOCTOR)->assertSessionHas('message.kind', 'done');
});

it('wants a dose or a reason, who held, and looks twice at a strange number', function (): void {
    $room = ($this->machine)();
    $chest = ($this->exam)('Chest');
    ($this->accept)();
    $go = function (string $at) use ($room, $chest): ImageOrder {
        $o = ($this->order)($this->sipho, $chest);
        ($this->plan)($o, $room, $at);
        ($this->ask)($o, ['before' => 'no'], ['born' => '1975-01-20']);

        return $o;
    };
    $o = $go('10:15');
    ($this->made)($o, ['dose' => []])->assertSessionHasErrors('dose');
    ($this->made)($o, ['exposures' => 1, 'repeats' => 1, 'why' => 'moved'])->assertSessionHasErrors('exposures');
    ($this->made)($o, ['repeats' => 1])->assertSessionHasErrors('why');
    ($this->made)($o, ['held' => 'family'])->assertSessionHasErrors('holder');
    ($this->made)($o, ['held' => 'family', 'holder' => 'Nomsa Khumalo'])->assertSessionHasErrors('holderFits');
    ($this->made)($o, ['held' => 'family', 'holder' => 'Nomsa Khumalo', 'holderFits' => true])->assertSessionHas('message.kind', 'done');

    foreach (range(1, 9) as $n) {
        ($this->made)($go(sprintf('%02d:%02d', 11 + intdiv($n, 3), 20 * ($n % 3))))->assertSessionHas('message.kind', 'done');
    }

    $p = $go('15:00');
    ($this->made)($p, ['dose' => ['dap' => 62]])->assertSessionHas('doubts')->assertSessionHas('message.kind', 'stopped');
    expect(($this->now)($p)->state)->toBe('ready');
    ($this->made)($p, ['dose' => ['dap' => 62], 'sure' => true])->assertSessionHas('message.kind', 'done');

    // The level is for the middle of many, and needs a source.
    ($this->as)(IM_RADIO)->post('/centre/imaging/setup/exams', ['id' => $chest, 'name' => 'Chest', 'kind' => 'xray', 'minutes' => 20, 'level' => 50])->assertSessionHasErrors('level_from');
    ($this->as)(IM_RADIO)->post('/centre/imaging/setup/exams', ['id' => $chest, 'name' => 'Chest', 'kind' => 'xray', 'minutes' => 20, 'level' => 50, 'levelFrom' => 'Our physicist, 2027'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)('/centre/imaging/register')['register']['doses'][0])->toMatchArray(['count' => 11, 'middle' => 62, 'level' => 50]);
});

it('reads the file of a machine, compares the person, and keeps it locked', function (): void {
    $room = ($this->machine)();
    ($this->accept)();
    $o = ($this->order)($this->lerato, ($this->exam)('Knee', more: ['sided' => true]), ['side' => 'left']);
    ($this->plan)($o, $room);
    $send = fn (string $bytes, array $more = [], string $name = 'a.dcm', string $by = IM_RADIO) => ($this->step)($o, 'files', ['file' => UploadedFile::fake()->createWithContent($name, $bytes), ...$more], $by);
    $send(dicom())->assertSessionHas('message.kind', 'stopped');
    ($this->ask)($o, ['before' => 'no']);
    $send(dicom(['00100030' => ['DA', '19790415']]), ['sure' => true])->assertSessionHas('message.text', 'Stop. This file says another birth date. It belongs to somebody else, or the wrong name was chosen at the machine.');
    $send(dicom(['00100010' => ['PN', 'NDLOVU^THEMBA'], '00200062' => ['CS', 'R']]))->assertSessionHas('doubts', ['The file says the name "NDLOVU THEMBA".', 'The order says left, the file says right.']);
    expect(($this->in)(fn (): int => ImageFile::query()->count()))->toBe(0);
    $send(dicom())->assertSessionHas('message.title', 'The picture is here');
    $send(dicom(), by: IM_DOCTOR)->assertSessionHas('message.kind', 'stopped');

    // 0.62 dGy·cm² are 62 mGy·cm², and 6.2 on the screen of this machine.
    $page = ($this->props)("/centre/imaging/orders/{$o->id}")['order'];
    expect($page['doseFromFile'])->toBe(['dap' => 6.2])->and($page['files'])->toHaveCount(1);
    $file = "/centre/imaging/orders/{$o->id}/files/{$page['files'][0]['id']}";
    $jpg = ($this->as)(IM_DOCTOR)->get($file)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
    expect(getimagesizefromstring($jpg))->toMatchArray([0 => 4, 1 => 3])->and(($this->as)(IM_DOCTOR)->get("{$file}/whole")->assertOk()->getContent())->toBe(dicom());
    ($this->as)(IM_DESK)->get($file)->assertForbidden();
    ($this->as)(IM_NURSE)->get($file)->assertForbidden();

    foreach (Storage::disk('local')->allFiles('images') as $path) {
        expect((string) Storage::disk('local')->get($path))->not->toContain('KHUMALO')->not->toContain('JFIF');
    }

    ($this->as)(IM_RADIO)->post("{$file}/hide", ['why' => 'Other patient'])->assertSessionHas('message.kind', 'done');
    ($this->as)(IM_DOCTOR)->get($file)->assertNotFound();
    // Put away, not deleted.
    expect(Storage::disk('local')->allFiles('images'))->toHaveCount(2);
    $far = openCentre('Far away', IM_OTHER);
    ($this->in)(fn () => StaffMember::query()->update(['roles' => ['centre-owner', 'radiologist']]), $far);
    at($this, IM_OTHER, $far)->get("/centre/imaging/orders/{$o->id}")->assertNotFound();
});

it('opens files in both ways of writing, and does not fall over broken ones', function (): void {
    foreach ([[true, '1.2.840.10008.1.2.1'], [false, '1.2.840.10008.1.2']] as [$named, $syntax]) {
        $d = DicomFile::open(dicom(named: $named, syntax: $syntax));
        expect($d->says())->toMatchArray(['name' => 'KHUMALO LERATO', 'birth' => '1980-04-15', 'side' => 'left', 'dose' => ['dap' => 62.0]])->and($d->picture())->not->toBeNull();
    }

    // Packed: kept, but not shown. The size in the head is a lie: not shown either.
    expect(DicomFile::open(dicom(syntax: '1.2.840.10008.1.2.4.50'))->picture())->toBeNull()->and(DicomFile::open(dicom(wide: 60000, high: 60000))->picture())->toBeNull();
    expect(fn () => DicomFile::open(dicom(syntax: '1.2.840.10008.1.2.2')))->toThrow(Refusal::class)->and(fn () => DicomFile::open(str_repeat('x', 500)))->toThrow(Refusal::class);
    mt_srand(7);

    foreach (range(1, 400) as $_) {
        $broken = dicom();

        foreach (range(1, 6) as $__) {
            $broken[mt_rand(132, strlen($broken) - 1)] = chr(mt_rand(0, 255));
        }

        try {
            $d = DicomFile::open(substr($broken, 0, mt_rand(201, strlen($broken))));
            $d->says();
            $d->picture();
        } catch (Refusal) {
            continue;
        }
    }
});

it('is closed without the switch, for people without business here, and nobody can delete the register', function (): void {
    $room = ($this->machine)();
    $o = ($this->order)($this->lerato, ($this->exam)('Chest'));
    expect(collect(($this->props)("/centre/patients/{$this->lerato}", IM_DOCTOR)['specialists'])->firstWhere('key', 'imaging')['words'])->toBe('1 to be made, 0 made');
    ($this->as)(IM_RADIO)->get("/centre/imaging/patients/{$this->lerato}")->assertForbidden();
    expect(($this->in)(fn (): string => (string) DB::table('image_orders')->where('id', $o->id)->value('about')))->not->toContain('Pain');

    foreach (['image_orders' => ['delete'], 'image_lines' => ['delete', 'update'], 'image_accepts' => ['update']] as $table => $steps) {
        foreach ($steps as $step) {
            expect(fn () => ($this->in)(fn () => DB::transaction(fn () => $step === 'delete' ? DB::table($table)->delete() : DB::table($table)->update(['centre_id' => $this->centre->id]))))->toThrow(QueryException::class);
        }
    }

    ($this->turn)('back');
    ($this->as)(IM_RADIO)->get('/centre/imaging')->assertNotFound();
    ($this->plan)($o, $room)->assertNotFound();
    expect(($this->props)('/centre', IM_DOCTOR)['imaging'])->toBeNull();
});

it('makes a filled centre to try, and asks the database not too often', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821501099', 'name' => 'Picture demo', '--imaging' => '0821501098'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Picture demo')->sole();
    app()->forgetScopedInstances();
    DB::enableQueryLog();
    $board = at($this, '0821501098', $centre)->get('/centre/imaging')->assertOk()->viewData('page')['props']['board'];
    expect(count(DB::getQueryLog()))->toBeLessThan(110)->and($board['stopped'])->toHaveCount(1)->and($board['waiting'])->toHaveCount(2)->and($board['waiting'][0]['urgent'])->toBeTrue()->and($board['numbers']['repeats'])->toBeGreaterThan(3);
});

it('knows on the next day what goes on over midnight', function (): void {
    ($this->accept)();
    $room = ($this->machine)('Night room', 'xray', ['from' => '00:00', 'until' => '23:45']);
    $exam = ($this->exam)('Chest');
    ($this->plan)(($this->order)($this->lerato, $exam), $room, '23:50')->assertSessionHas('message.kind', 'done');
    $next = ($this->props)('/centre/imaging?day=2027-06-08');
    $board = $next['board'] ?? $next;
    expect($board['planned'])->toBe([])->and($board['before'])->toHaveCount(1)->and($board['before'][0])->toMatchArray(['machineId' => $room, 'at' => '2027-06-08 00:00', 'minutes' => 10]);
    $late = ($this->order)($this->sipho, $exam);
    ($this->as)(IM_RADIO)->post("/centre/imaging/orders/{$late->id}/plan", ['machine' => $room, 'at' => '2027-06-08 00:00'])->assertSessionHasErrors('at');
    ($this->as)(IM_RADIO)->post("/centre/imaging/orders/{$late->id}/plan", ['machine' => $room, 'at' => '2027-06-08 00:15'])->assertSessionHas('message.kind', 'done');
});
