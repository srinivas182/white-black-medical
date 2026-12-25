<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Safety\SafetyNotice;
use App\Safety\TellCentre;
use App\Safety\WorkPaper;
use App\Scripts\Dispensing;
use App\Scripts\Prescription;
use App\Shelf\ShelfGive;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfPull;
use App\Shelf\ShelfStock;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const SHELF_OWNER = '0821234911';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => SHELF_OWNER, '--scripts' => true, '--shelf' => true]);
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $phones = ($this->in)(fn (): array => StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->roles[0] => $m->phone])->all());
    ($this->in)(fn () => StaffMember::query()->update(['status' => 'active']));
    $this->nurse = $phones['nurse'];
    $this->desk = $phones['receptionist'];
    $this->go = fn (string $method, string $path, array $data = [], ?string $phone = null) => at($this, $phone ?? SHELF_OWNER, $this->centre)->from('/centre/shelf')->{$method}("/centre/shelf{$path}", $data);
    $this->props = fn (string $path, ?string $phone = null): array => ($this->go)('get', $path, [], $phone)->assertOk()->viewData('page')['props'];
    $this->item = fn (string $name): ShelfItem => ($this->in)(fn (): ShelfItem => ShelfItem::query()->where('name', $name)->sole());
    $this->stock = fn (string $batch): ShelfStock => ($this->in)(fn (): ShelfStock => ShelfStock::query()->where('batch', $batch)->orderBy('id')->firstOrFail());
    $this->key = fn (): string => (string) str()->uuid();
    $this->put = fn (array $change = [], ?string $phone = null) => ($this->go)('post', '/in', ['key' => ($this->key)(), 'item' => ($this->item)('Exampril')->id, 'place' => 'Medicine cupboard', 'batch' => 'NEW1', 'ends' => '2028-06-30', 'amount' => 30, 'from' => 'Demo Wholesaler', ...$change], $phone);
    $this->script = fn (): Prescription => ($this->in)(fn (): Prescription => Prescription::query()->orderByDesc('number')->firstOrFail());
});

it('puts goods in by batch, and what ends first goes first', function (): void {
    ($this->put)(['batch' => '', 'ends' => ''])->assertSessionHasErrors('batch');
    ($this->put)(['ends' => '2027-01-04'])->assertSessionHasErrors('ends');
    $key = ($this->key)();
    ($this->put)(['key' => $key])->assertSessionHasNoErrors();
    ($this->put)(['key' => $key]);
    expect(($this->stock)('NEW1')->count)->toBe(30);
    ($this->put)(['batch' => 'new-1', 'ends' => '2029-01-01'])->assertSessionHasErrors('ends');
    ($this->put)(['batch' => 'new-1', 'place' => 'Store room'])->assertSessionHasNoErrors();
    ($this->put)(['item' => '', 'name' => 'exampril', 'strength' => '10 MG', 'unit' => 'tablets', 'schedule' => '3'])->assertSessionHasErrors('name');
    // 28 tablets of EX101 are there (56), so nobody takes from a later one.
    $script = ($this->script)();
    ($this->go)('post', "/give/{$script->id}", ['key' => ($this->key)(), 'line' => 0, 'item' => ($this->item)('Exampril')->id, 'amount' => 28])->assertSessionHasNoErrors();
    $picks = ($this->in)(fn (): array => ShelfGive::query()->where('line', 0)->sole()->picks);
    expect($picks)->toBe([['stock' => ($this->stock)('EX101')->id, 'amount' => 28]]);
});

it('reads the barcode of a box', function (): void {
    ($this->go)('postJson', '/scan', ['code' => '(01)06001234567899(17)280630(10)ABC1'])->assertOk()->assertJson(['item' => ($this->item)('Exampril')->id, 'batch' => 'ABC1', 'ends' => '2028-06-30']);
});

it('hands out medicine only after a second look, by somebody with a licence, and a pharmacy sees what is left', function (): void {
    $script = ($this->script)();
    $give = ($this->in)(fn (): ShelfGive => ShelfGive::query()->sole());
    // The nurse prepared a controlled one. She has no licence, and may not do both.
    ($this->go)('post', "/ready/{$give->id}/out", ['looked' => true], $this->nurse)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'own licence'));
    ($this->in)(fn () => WorkPaper::create(['staff_member_id' => $give->prepared_by, 'kind' => 'dispensing', 'number' => 'DL 2', 'ends_on' => '2027-12-31']));
    ($this->go)('post', "/ready/{$give->id}/out", ['looked' => true], $this->nurse)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'Somebody else'));
    ($this->go)('post', "/ready/{$give->id}/out")->assertSessionHasErrors('looked');
    ($this->go)('post', "/ready/{$give->id}/out", ['looked' => true])->assertSessionHas('message.title', 'Handed out');
    ($this->go)('post', "/ready/{$give->id}/out", ['looked' => true])->assertSessionHas('message.text', 'It was handed out already.');
    expect(($this->stock)('IV9')->count)->toBe(60);
    ($this->in)(function () use ($script): void {
        $given = Dispensing::query()->where('prescription_id', $script->id)->sole();
        expect($given->details)->toMatchArray(['amount' => '30', 'pharmacist' => 'Dr Naledi Mokoena', 'registration' => 'DL 0000001', 'note' => 'Batch IV9']);
        $move = ShelfMove::query()->with('second')->where('kind', 'given')->sole();
        expect($move->balance)->toBe(60)->and($move->patient_id)->toBe($script->patient_id)->and($move->second?->staff_member_id)->not->toBe($move->staff_member_id);
    });
    ($this->go)('post', "/give/{$script->id}", ['key' => ($this->key)(), 'line' => 1, 'item' => ($this->item)('Invental')->id, 'amount' => 1])->assertSessionHas('message.text', 'All of this medicine has been given already.');
});

it('stops the wrong strength, a prescription that was stopped, and an ended licence', function (): void {
    $script = ($this->script)();
    $prepare = fn (string $item, array $change = []) => ($this->go)('post', "/give/{$script->id}", ['key' => ($this->key)(), 'line' => 0, 'item' => ($this->item)($item)->id, 'amount' => 28, ...$change]);
    $prepare('Invental')->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'The doctor wrote 10 mg'));
    ($this->put)(['item' => '', 'name' => 'Otherpril', 'strength' => '10mg', 'unit' => 'tablets', 'schedule' => '3', 'batch' => 'OP1'])->assertSessionHasNoErrors();
    $prepare('Otherpril')->assertSessionHasErrors('same');
    $prepare('Exampril', ['amount' => 29])->assertSessionHasErrors('amount');
    $prepare('Otherpril', ['same' => true])->assertSessionHasNoErrors();
    $give = ($this->in)(fn (): ShelfGive => ShelfGive::query()->where('line', 0)->sole());
    ($this->in)(fn () => WorkPaper::query()->where('kind', 'dispensing')->update(['ends_on' => '2027-01-04']));
    ($this->go)('post', "/ready/{$give->id}/out", ['looked' => true])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'own licence'));
    ($this->in)(fn () => WorkPaper::query()->where('kind', 'dispensing')->update(['ends_on' => '2027-12-31']));
    ($this->in)(fn () => Prescription::query()->whereKey($script->id)->update(['stopped_at' => now(), 'stopped_because' => 'wrong']));
    ($this->go)('post', "/ready/{$give->id}/out", ['looked' => true])->assertSessionHas('message.text', 'The doctor has stopped this prescription. Give nothing.');
    // Nothing left the shelf.
    expect(($this->stock)('OP1')->count)->toBe(30);
});

it('lets a doctor who works alone hand out a controlled medicine, with the reason in the book', function (): void {
    ($this->in)(fn () => StaffMember::query()->whereKeyNot(StaffMember::query()->get()->firstWhere('name', 'Dr Naledi Mokoena')->id)->update(['status' => 'stopped']));
    $old = ($this->in)(fn (): ShelfGive => ShelfGive::query()->sole());
    ($this->go)('post', "/ready/{$old->id}/stop")->assertSessionHas('message.title', 'Stopped');
    ($this->go)('post', "/give/{$old->prescription_id}", ['key' => ($this->key)(), 'line' => 1, 'item' => $old->item_id, 'amount' => 30])->assertSessionHasNoErrors();
    $give = ($this->in)(fn (): ShelfGive => ShelfGive::query()->where('state', 'ready')->sole());
    ($this->go)('post', "/ready/{$give->id}/out", ['looked' => true])->assertSessionHasErrors('alone');
    ($this->go)('post', "/ready/{$give->id}/out", ['looked' => true, 'alone' => 'I work alone'])->assertSessionHas('message.title', 'Handed out');
});

it('keeps a book for controlled medicines that nobody can change, with two names', function (): void {
    ($this->put)(['item' => ($this->item)('Mordemol')->id, 'batch' => 'MD4', 'amount' => 10])->assertSessionHasNoErrors();
    $move = ($this->in)(fn (): ShelfMove => ShelfMove::query()->orderByDesc('id')->firstOrFail());
    ($this->go)('post', "/book/{$move->id}/second")->assertSessionHas('message.text', 'You wrote this line. Somebody else has to look at it.');
    ($this->go)('post', "/book/{$move->id}/second", [], $this->nurse)->assertSessionHas('message.title', 'Your name is in the book');
    $stock = ($this->stock)('MD3');
    $waste = ['key' => ($this->key)(), 'amount' => 2, 'why' => 'broken'];
    ($this->go)('post', "/stock/{$stock->id}/waste", $waste)->assertSessionHasErrors('words');
    ($this->go)('post', "/stock/{$stock->id}/waste", [...$waste, 'words' => 'P. Nkosi, pharmacist'])->assertSessionHasNoErrors();
    $book = ($this->props)('/book?item='.($this->item)('Mordemol')->id)['book'];
    expect(array_column($book['lines'], 'balance'))->toBe([20, 30, 28])->and($book['lines'][2])->toMatchArray(['inWords' => 'two', 'second' => null])->and($book['lines'][1]['second'])->toBe('Thandi Radebe')->and($book['quarters'][0])->toBe(['day' => '2026-12-31', 'balance' => 0]);
    // Moving it to another place is no line in the book.
    ($this->go)('post', "/stock/{$stock->id}/move", ['key' => ($this->key)(), 'amount' => 5, 'place' => 'Room 2'])->assertSessionHasNoErrors();
    expect(($this->props)('/book?item='.($this->item)('Mordemol')->id)['book']['lines'])->toHaveCount(3);
    ($this->in)(fn () => DB::table('shelf_moves')->update(['amount' => 1]));
})->throws(QueryException::class);

it('counts without telling what should be there, and asks why it is different', function (): void {
    [$good, $wrong] = [($this->stock)('EX101'), ($this->stock)('TC77')];
    expect(($this->props)('/count?place=Medicine+cupboard')['list']['rows'][0])->not->toHaveKey('count');
    $lines = [$good->id => ['found' => '56', 'why' => ''], $wrong->id => ['found' => '58', 'why' => '']];
    ($this->go)('post', '/count', ['key' => ($this->key)(), 'place' => 'Medicine cupboard', 'lines' => $lines])->assertSessionHasErrors("lines.{$wrong->id}");
    $lines[$wrong->id]['why'] = 'Used and not written down';
    ($this->go)('post', '/count', ['key' => ($this->key)(), 'place' => 'Medicine cupboard', 'lines' => $lines])->assertSessionHas('message.title', '2 counted');
    expect(($this->stock)('TC77')->count)->toBe(58);
});

it('takes what a treatment used off the shelf, and brings it back when the treatment was never true', function (): void {
    $patient = ($this->in)(fn (): Patient => Patient::query()->orderByDesc('file_number')->firstOrFail());
    $stock = ($this->stock)('S50');
    $treat = fn (int $count, ?string $key = null) => at($this, $this->nurse, $this->centre)->from("/centre/patients/{$patient->id}/care")->post("/centre/patients/{$patient->id}/treatments", ['key' => $key ?? ($this->key)(), 'what' => 'Injection', 'items' => [['name' => 'x', 'count' => $count, 'batch' => '', 'stock' => $stock->id]]]);
    $treat(181)->assertSessionHas('message.text', 'Only 180 of Syringe 5 ml are here. Count the shelf again.');
    $key = ($this->key)();
    $treat(2, $key)->assertSessionHas('message.title', 'Written down');
    $treat(2, $key);
    expect(($this->stock)('S50')->count)->toBe(178);
    $treatment = ($this->in)(fn () => DB::table('treatments')->where('patient_id', $patient->id)->value('id'));
    at($this, $this->nurse, $this->centre)->post("/centre/patients/{$patient->id}/treatments/{$treatment}/undo", ['why' => 'Wrong person'])->assertSessionHas('message.title', 'Taken back');
    expect(($this->stock)('S50')->count)->toBe(180);
});

it('pulls back a batch: closed at once, four patients told, no word about health', function (): void {
    ($this->go)('post', '/pulls', ['item' => ($this->item)('Wound bandage')->id, 'batch' => 'b-200', 'why' => 'Not sterile, letter of the maker'])->assertSessionHas('message.title', 'Nobody can give it any more');
    $pull = ($this->in)(fn (): ShelfPull => ShelfPull::query()->sole());
    $page = ($this->props)("/pulls/{$pull->id}")['pull'];
    expect($page['numbers'])->toMatchArray(['found' => 4, 'told' => 0, 'left' => 4])->and($page['aside'])->toBe(18);
    ($this->put)(['item' => ($this->item)('Wound bandage')->id, 'batch' => 'B200', 'ends' => ''])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'pulled back'));
    $first = ($this->in)(function (): Patient {
        $first = Patient::query()->orderBy('file_number')->firstOrFail();
        $first->update(['messages' => 'stop']);

        return $first;
    });
    $before = ($this->in)(fn (): int => CentreMessage::query()->where('template', 'batch_pulled')->count());
    $this->travel(4)->minutes();
    ($this->go)('post', "/pulls/{$pull->id}/tell")->assertSessionHas('message.title', '3 messages are on the way');
    ($this->go)('post', "/pulls/{$pull->id}/tell")->assertSessionHas('message.title', '0 messages are on the way');
    ($this->in)(fn () => expect(CentreMessage::query()->where('template', 'batch_pulled')->count() - $before)->toBe(3)->and(json_encode(CentreMessage::query()->where('template', 'batch_pulled')->firstOrFail()->values))->not->toContain('andage'));
    $page = ($this->props)("/pulls/{$pull->id}")['pull'];
    expect($page['minutes'])->toBe(4)->and($page['people'][0])->toMatchArray(['patient' => $first->id, 'state' => 'call']);
    ($this->go)('post', "/pulls/{$pull->id}/people/{$page['people'][0]['id']}", ['note' => 'Brings it back'])->assertSessionHas('message.title', 'Written down');
    expect(($this->props)("/pulls/{$pull->id}")['pull']['numbers'])->toMatchArray(['reached' => 1, 'left' => 3]);
});

it('closes a batch by itself when the vendor calls it back', function (): void {
    $this->artisan('demo:shop', ['phone' => '0841234912', 'name' => 'Shelf Shop']);
    $product = DB::table('products')->first();
    ($this->in)(fn () => ShelfItem::query()->where('name', 'Syringe')->update(['product_id' => $product->id]));
    $notice = SafetyNotice::create(['kind' => 'recall', 'vendor_id' => $product->vendor_id, 'product_id' => $product->id, 'product' => 'Syringe', 'batch' => 'S 50', 'title' => 'Do not use', 'words' => 'It leaks at the side', 'todo' => 'Put it aside', 'sender' => 'Shelf Shop'])->refresh();
    TellCentre::dispatchSync($notice->id, $this->centre->id);
    ($this->in)(fn () => expect(ShelfPull::query()->sole())->notice_id->toBe($notice->id)->started_by->toBeNull());
    expect(collect(($this->props)('')['board']['items'])->firstWhere('name', 'Syringe')['left'])->toBe(0);
});

it('shows names of patients only to people who give care or medicine', function (): void {
    ($this->go)('get', '', [], $this->desk)->assertForbidden();
    ($this->go)('get', '/book', [], $this->desk)->assertForbidden();
    ($this->go)('post', '/pulls', ['item' => ($this->item)('Wound bandage')->id, 'batch' => 'B200', 'why' => 'Not sterile']);
    ($this->in)(fn () => StaffMember::query()->get()->firstWhere('name', 'Dr Naledi Mokoena')->update(['roles' => ['centre-owner']]));
    $pull = ($this->in)(fn (): ShelfPull => ShelfPull::query()->sole());
    expect(($this->props)("/pulls/{$pull->id}")['pull'])->people->toBeNull()->numbers->toMatchArray(['found' => 4]);
    ($this->go)('post', "/pulls/{$pull->id}/tell")->assertForbidden();
    expect(collect(($this->props)('/items/'.($this->item)('Wound bandage')->id)['item']['moves'])->pluck('patient')->filter()->all())->toBe([]);
    ($this->go)('get', '/give')->assertForbidden();
});

it('works in the care app, and is not there without the update', function (): void {
    app()->forgetScopedInstances();
    $t = Account::forPhone(Phone::from(SHELF_OWNER))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    $app = fn (string $method, string $path, array $data = []) => $this->withToken($t->plainTextToken)->{$method}("/api/v1/centres/{$this->centre->id}/shelf{$path}", $data);
    $give = ($this->in)(fn (): ShelfGive => ShelfGive::query()->sole());
    $app('getJson', '')->assertOk()->assertJsonPath('licence', true)->assertJsonPath('board.gives.0.id', $give->id);
    $app('postJson', "/ready/{$give->id}/out", ['looked' => true])->assertOk()->assertJsonCount(0, 'board.gives');
    Update::query()->where('key', 'shelf')->update(['state' => 'back']);
    app()->forgetScopedInstances();
    cache()->flush();
    $app('getJson', '')->assertNotFound();
    ($this->go)('get', '')->assertNotFound();
});
