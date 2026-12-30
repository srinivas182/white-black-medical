<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Look\CentreLook;
use App\Look\Colour;
use App\Look\Looks;
use App\Messages\CentreMessage;
use App\Messages\OwnTexts;
use App\Messages\PrivateWords;
use App\Messages\Templates;
use App\Online\PayLinks;
use App\Queue\Screens;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request as Call;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

const PAINTER = '0821111111';
const HELPING = '0836666666';

function inLook(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

/** A picture file with a coloured block in the middle. */
function drawn(string $kind = 'png', int $wide = 800, int $high = 300, array $colour = [192, 42, 114]): string
{
    $picture = imagecreatetruecolor($wide, $high);
    imagealphablending($picture, false);
    imagesavealpha($picture, true);
    imagefill($picture, 0, 0, (int) imagecolorallocatealpha($picture, 255, 255, 255, 127));
    imagefilledrectangle($picture, intdiv($wide, 4), intdiv($high, 4), intdiv($wide, 2), intdiv($high, 2), (int) imagecolorallocate($picture, ...$colour));
    ob_start();
    match ($kind) {
        'png' => imagepng($picture), 'jpg' => imagejpeg($picture), 'webp' => imagewebp($picture), 'gif' => imagegif($picture),
    };

    return (string) ob_get_clean();
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->artisan('demo:centre', ['phone' => PAINTER, '--online' => true]);
    $this->centre = Centre::query()->sole();
    inLook($this->centre, fn () => app(Team::class)->invite(Phone::from(HELPING), 'Zodwa Sithole', ['practice-manager'], StaffMember::query()->firstOrFail()));
    $this->go = fn (string $method, string $path, array $data = [], string $phone = PAINTER) => at($this, $phone, $this->centre)->from('/centre/settings/look')->{$method}("/centre/settings/{$path}", $data);
    $this->upload = fn (string $file, string $name = 'logo.png') => ($this->go)('post', 'look/logo', ['logo' => UploadedFile::fake()->createWithContent($name, $file)]);
    $this->paint = fn (array $change = []) => ($this->go)('put', 'look', ['name' => 'Sunrise Family Care', 'message_name' => 'Sunrise', 'colour' => '#0B7450', ...$change]);
    $this->write = fn (string $key, string $text) => ($this->go)('put', "texts/{$key}", ['text' => $text]);
});

it('shows the own look on the menu, payment page, papers, television and when booking', function (): void {
    ($this->paint)()->assertSessionHas('message.kind', 'done');
    ($this->upload)(drawn())->assertSessionHas('message.kind', 'done');
    $logo = inLook($this->centre, fn () => app(Looks::class)->of($this->centre)->logo);
    $front = ['colour' => '#0b7450', 'logo' => $logo];

    ($this->go)('get', 'look')->assertInertia(fn (AssertableInertia $p) => $p->where('centre.name', 'Sunrise Family Care')->where('look', $front)->where('own.registered', 'Sunrise Medical Centre'));

    [$bill, $word] = inLook($this->centre, function (): array {
        $bill = Bill::query()->where('number', 1)->sole();

        return [$bill, basename(app(PayLinks::class)->make($bill))];
    });
    // A stranger may not use a borrowed name for a payment: the registered name stands next to it.
    $this->get("/pay/{$word}")->assertInertia(fn (AssertableInertia $p) => $p->where('bill.centre', 'Sunrise Family Care')->where('bill.registered', 'Sunrise Medical Centre')->where('bill.look', $front));
    // The bill is a paper for the tax office, so it keeps the registered name.
    at($this, PAINTER, $this->centre)->get("/centre/bills/{$bill->id}/paper")->assertInertia(fn (AssertableInertia $p) => $p->where('look', $front)->where('bill.details.centre', 'Sunrise Medical Centre'));
    at($this, PAINTER, $this->centre)->get('/centre/cash/paper')->assertInertia(fn (AssertableInertia $p) => $p->where('paper.look', $front));
    at($this, PAINTER, $this->centre)->get('/centre/settings/look');

    app()->forgetScopedInstances();
    $code = app(Screens::class)->code('television');
    inLook($this->centre, fn () => app(Screens::class)->connect($code, 'Waiting room', $this->centre, StaffMember::query()->firstOrFail()));
    $this->withCookie('waiting_screen', 'television')->get('/screen')->assertInertia(fn (AssertableInertia $p) => $p->where('data.centre', 'Sunrise Family Care')->where('data.look', $front));

    at($this, '0845550000')->get('/me/book?find=family')->assertInertia(fn (AssertableInertia $p) => $p->where('places.0.name', 'Sunrise Family Care')->where('places.0.logo', $logo));
    at($this, '0845550000')->get('/me/book?find=medical')->assertInertia(fn (AssertableInertia $p) => $p->where('places.0.name', 'Sunrise Family Care'));
    at($this, '0845550000')->get("/me/book/{$this->centre->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('centre.look', $front)->has('holidays'));

    $picture = $this->get($logo)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeaderMissing('Set-Cookie');
    expect($picture->headers->get('Cache-Control'))->toContain('immutable')->and(getimagesizefromstring($picture->getContent()))->toMatchArray([640, 240, IMAGETYPE_PNG]);
    ($this->go)('delete', 'look/logo')->assertSessionHas('message.kind', 'done');
    $this->get($logo)->assertNotFound();
});

it('draws each logo again and refuses what is not a usable picture', function (): void {
    foreach (['jpg', 'webp'] as $kind) {
        ($this->upload)(drawn($kind), "logo.{$kind}")->assertSessionHas('message.kind', 'done');
    }

    // Words hidden behind the picture are gone.
    ($this->upload)(drawn().'<?php echo "hidden"; ?>')->assertSessionHas('message.kind', 'done');
    expect(base64_decode((string) CentreLook::query()->sole()->logo))->not->toContain('hidden')->toStartWith("\x89PNG");

    foreach ([
        [drawn('gif'), 'not a picture we can use'],
        ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'not a picture we can use'],
        ['just words', 'not a picture we can use'],
        [substr(drawn(), 0, 60), 'broken'],
        [drawn(wide: 20, high: 20), 'too small'],
        [drawn(colour: [255, 255, 255]), 'is white'],
        // The start of a PNG that says it is 30000 by 30000.
        ["\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNCCCCC', 30000, 30000, 8, 6, 0, 0, 0).pack('N', 0), 'too large'],
    ] as [$file, $words]) {
        ($this->upload)($file)->assertSessionHas('message.kind', 'stopped');
        expect(session('message.text'))->toContain($words);
    }

    ($this->upload)(str_repeat('x', 2_200_000))->assertSessionHasErrors('logo');
});

it('takes only a colour with readable white words', function (): void {
    foreach (['#f0b429', '#ffffff', '#3dbcd8'] as $light) {
        ($this->paint)(['colour' => $light])->assertSessionHas('message.kind', 'stopped');
    }

    ($this->paint)(['colour' => 'red;} body{display:none'])->assertSessionHasErrors('colour');
    ($this->paint)(['name' => 'A {link}'])->assertSessionHasErrors('name');
    ($this->paint)(['message_name' => 'Hope HIV Centre'])->assertSessionHas('message.text', '"hiv" tells why somebody comes to you. Choose another name for messages.');
    expect(CentreLook::query()->count())->toBe(0)
        // The same numbers as contrast() in packages/design.
        ->and(round(Colour::onWhite('#767676'), 2))->toBe(4.54)->and(Colour::isReadable('#777777'))->toBeFalse()->and(round(Colour::onWhite('#000000'), 1))->toBe(21.0);
});

it('lets only the owner change look and texts, and only of the own centre', function (): void {
    foreach ([['get', 'look'], ['put', 'look'], ['post', 'look/logo'], ['delete', 'look/logo'], ['get', 'texts'], ['put', 'texts/bill'], ['delete', 'texts/bill']] as [$method, $path]) {
        ($this->go)($method, $path, phone: HELPING)->assertForbidden();
    }

    ($this->paint)();
    $this->artisan('demo:centre', ['phone' => '0829990000', 'name' => 'Hill Clinic']);
    $other = Centre::query()->where('name', 'Hill Clinic')->sole();
    inLook($other, function (): void {
        expect(CentreLook::query()->whereKey($this->centre->id)->update(['name' => 'Taken over']))->toBe(0)->and(CentreLook::query()->find($this->centre->id)?->name)->toBe('Sunrise Family Care');
    });
    expect(fn () => inLook($other, fn () => DB::table('centre_looks')->upsert(['for_centre_id' => $this->centre->id, 'name' => 'Taken over'], ['for_centre_id'], ['name'])))->toThrow(QueryException::class);
});

it('sends the own text by SMS, the approved one by WhatsApp, and remembers what was sent', function (): void {
    ($this->paint)();
    ($this->write)('bill_pay', '{centre} here. You can pay {open} of {total} for bill {number}: {link}')->assertSessionHas('message.kind', 'done');
    connectTo($this->centre, 'sms', 'bulksms', ['id' => 'a', 'secret' => 'b']);
    Http::fake(['api.bulksms.com/*' => Http::response([['id' => 'b1']], 201), 'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'w1']]])]);
    $bill = inLook($this->centre, fn () => Bill::query()->where('number', 1)->sole()->id);
    at($this, PAINTER, $this->centre)->post("/centre/bills/{$bill}/send")->assertSessionHas('message.kind', 'done');
    Http::assertSent(fn (Call $c): bool => str_starts_with((string) $c['body'], 'Sunrise here. You can pay R360 of R560 for bill 1: http'));

    // The text changes later. The outbox still shows what went out.
    ($this->go)('delete', 'texts/bill_pay')->assertSessionHas('message.kind', 'done');
    at($this, PAINTER, $this->centre)->get('/centre/messages')->assertInertia(fn (AssertableInertia $p) => $p->where('messages.0.text', fn (string $t): bool => str_starts_with($t, 'Sunrise here.')));

    ($this->write)('bill_pay', '{centre} here. You can pay {open} of {total} for bill {number}: {link}');
    connectTo($this->centre, 'whatsapp', 'whatsapp_cloud', ['phone_number_id' => '5', 'token' => 't', 'app_secret' => 's']);
    $this->travel(6)->minutes();
    at($this, PAINTER, $this->centre)->post("/centre/bills/{$bill}/send");
    // Meta fills the blanks in the order of the approved text, whatever our text says.
    Http::assertSent(fn (Call $c): bool => str_contains($c->url(), 'facebook') && array_column(array_slice($c['template']['components'][0]['parameters'], 0, 4), 'text') === ['Sunrise', '1', 'R560', 'R360']);
    at($this, PAINTER, $this->centre)->get('/centre/messages')->assertInertia(fn (AssertableInertia $p) => $p->where('messages.0.text', fn (string $t): bool => str_starts_with($t, 'Sunrise: bill 1 is R560.')));
    expect(inLook($this->centre, fn () => CentreMessage::query()->whereNotNull('own_text')->count()))->toBe(2);
});

it('refuses a text that tells too much, misses a blank, or hides a link', function (): void {
    foreach ([
        'See you {day} at {time}.' => 'Put {centre} into the text',
        '{centre} {centre}: {day} {time}' => 'stands there twice',
        '{centre}: {day} {time} {name}' => 'Use only the blanks',
        '{centre}: {day} {time} {' => 'Use only the blanks',
        '{centre}: come for your HIV test on {day} at {time}.' => '"hiv"',
        '{centre}: your H.I.V. visit, {day} {time}' => '"hiv"',
        '{centre}: diabetes check on {day} at {time}.' => '"diabetes"',
        '{centre}: isifo sikashukela, {day} {time}' => '"isifo"',
        '{centre}: bring your baby on {day} at {time}.' => '"baby"',
        '{centre}: {day} at {time}. See evil-pay.co.za' => 'Do not type a web address',
        '{centre}: {day} at {time}. '.str_repeat('Please come. ', 14) => 'too long',
    ] as $text => $words) {
        ($this->write)('visit_booked', $text)->assertSessionHasErrors('text');
        expect(session('errors')->first('text'))->toContain($words);
    }

    ($this->write)('visit_booked', "Hello from {centre}.\n See you {day},   {time}. Medical aid card? Bring it. Call 011 555 0100.")->assertSessionHasNoErrors();
    ($this->go)('get', 'texts')->assertInertia(fn (AssertableInertia $p) => $p->has('texts', 14)->where('texts.2.own', 'Hello from {centre}. See you {day}, {time}. Medical aid card? Bring it. Call 011 555 0100.'));

    // Codes and warnings about money stay ours.
    foreach (['sign_in_code', 'money_change', 'nothing'] as $key) {
        ($this->write)($key, 'x')->assertNotFound();
    }
});

it('has standard texts that pass its own check', function (): void {
    $words = app(PrivateWords::class);
    inLook($this->centre, function () use ($words): void {
        foreach (app(Templates::class)->own() as $t) {
            expect($words->in($t['text']))->toBeNull()->and(app(OwnTexts::class)->problem($t['key'], $t['text'], $this->centre))->toBeNull();
        }
    });

    foreach (['Please cancel in time', 'Bring your medical aid card', 'Prepare to pay', 'The doctor is ready', 'Our practice is closed', 'Dankie, sien jou', 'Siyabonga'] as $fine) {
        expect($words->in($fine))->toBeNull();
    }
});
