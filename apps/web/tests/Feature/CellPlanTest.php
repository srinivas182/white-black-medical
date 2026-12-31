<?php

declare(strict_types=1);

use App\CellSetup\CellPlan;
use App\CellSetup\PlanFetch;
use App\CellSetup\SetupFile;
use App\Hosting\CellGrowth;
use App\Hosting\CellSize;
use App\Watch\Cell;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const PLAN_ONE = '0820000001';
const PLAN_TWO = '0820000002';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    hqMember('hq-super-admin', PLAN_ONE);
    hqMember('hq-super-admin', PLAN_TWO);
    $this->said = ['title' => 'Cape Town 2', 'name' => 'za-2', 'address' => 'https://za2.example', 'country' => 'ZA', 'place' => 'Cape Town, South Africa', 'test' => false, 'person' => 'Zanele Dube', 'phone' => '0821970001'];
    $this->as = fn (string $who = PLAN_ONE): object => at($this, $who)->from('/hq/cell-plans');
    $this->make = function (array $more = []): CellPlan {
        ($this->as)()->post('/hq/cell-plans', [...$this->said, ...$more])->assertSessionHas('message.kind', 'done');

        return CellPlan::query()->whereNull('off_at')->where('name', $more['name'] ?? 'za-2')->sole();
    };
    $this->allow = function (CellPlan $p): string {
        ($this->as)(PLAN_TWO)->post("/hq/cell-plans/{$p->id}/allow")->assertSessionHas('message.kind', 'done');

        return (string) session('cell_code');
    };
    $this->ask = fn (string $code, string $mark = 'a') => $this->postJson('/api/cells/plan', ['code' => $code, 'mark' => str_repeat($mark, 64)]);
});

it('needs a second person, and only then the two cells know each other', function (): void {
    $p = ($this->make)();
    expect(Cell::query()->count())->toBe(0);
    ($this->as)()->post("/hq/cell-plans/{$p->id}/allow")->assertSessionHas('message.kind', 'stopped');
    ($this->as)(PLAN_TWO)->post("/hq/cell-plans/{$p->id}/code")->assertSessionHas('message.kind', 'stopped');
    $code = ($this->allow)($p);
    expect($code)->toMatch('/^[0-9a-f]{40}$/')->and(Cell::query()->sole()->name)->toBe('za-2');
    ($this->as)(PLAN_TWO)->post("/hq/cell-plans/{$p->id}/allow")->assertSessionHas('message.kind', 'stopped');
    // Whoever reads the database finds neither the code nor the secret, and nobody allows the own plan.
    $row = json_encode(DB::table('cell_plans')->first());
    expect($row)->not->toContain($code)->not->toContain(Cell::query()->sole()->secret)->not->toContain('Zanele Dube')
        ->and(fn () => DB::transaction(fn () => DB::table('cell_plans')->update(['yes_id' => DB::raw('made_id')])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('cell_plans')->update(['address' => 'https://other.example'])))->toThrow(QueryException::class);
});

it('gives the plan to the first server only, and that one can ask again', function (): void {
    $code = ($this->allow)(($this->make)());
    ($this->ask)($code)->assertOk()->assertJsonPath('plan.cell', 'za-2')->assertJsonPath('plan.secret', Cell::query()->sole()->secret)->assertHeader('Cache-Control', 'no-store, private');
    ($this->ask)($code)->assertOk();
    ($this->ask)($code, 'b')->assertNotFound();
    ($this->ask)(str_repeat('0', 40))->assertNotFound();
    $this->travel(25)->hours();
    ($this->ask)($code)->assertNotFound();
});

it('kills the old code with a new one, with a no, and when the cell works', function (): void {
    $p = ($this->make)();
    $old = ($this->allow)($p);
    ($this->as)()->post("/hq/cell-plans/{$p->id}/code")->assertSessionHas('message.kind', 'done');
    $new = (string) session('cell_code');
    ($this->ask)($old)->assertNotFound();
    ($this->ask)($new, 'b')->assertOk();
    Cell::query()->update(['report' => json_encode(['setup' => true, 'used' => 0, 'room' => 1000, 'version' => '1', 'test' => false, 'ok' => true, 'alarms' => 0, 'print' => ''])]);
    ($this->ask)($new, 'b')->assertNotFound();
    ($this->as)()->post("/hq/cell-plans/{$p->id}/drop", ['why' => 'Not needed'])->assertSessionHas('message.kind', 'stopped');
    // The page forgets the secret of a plan whose cell works.
    ($this->as)()->get('/hq/cell-plans')->assertOk();
    expect($p->refresh()->secret)->toBeNull();

    $second = ($this->make)(['name' => 'za-3', 'address' => 'https://za3.example']);
    $code = ($this->allow)($second);
    ($this->as)()->post("/hq/cell-plans/{$second->id}/drop", ['why' => 'The offer was too high'])->assertSessionHas('message.kind', 'done');
    ($this->ask)($code)->assertNotFound();
    expect(Cell::query()->whereKey('za-3')->exists())->toBeFalse();
    ($this->make)(['name' => 'za-3', 'address' => 'https://za3.example']);
});

it('refuses what cannot work before anybody rents a server', function (array $wrong, string $field): void {
    ($this->make)();
    $answer = ($this->as)()->post('/hq/cell-plans', [...$this->said, 'name' => 'za-9', 'address' => 'https://za9.example', ...$wrong]);
    $field === '' ? $answer->assertSessionHas('message.kind', 'stopped') : $answer->assertSessionHasErrors($field);
    expect(CellPlan::query()->count())->toBe(1);
})->with([
    'the same name' => [['name' => 'za-2'], ''], 'our own name' => [['name' => 'za-1'], ''], 'the same address' => [['address' => 'https://za2.example'], ''], 'an unknown country' => [['country' => 'QQ', 'phone' => '+27821970001'], 'country'], 'a page in the address' => [['address' => 'https://za9.example/hq'], 'address'],
    'signs that a file cannot hold' => [['place' => 'Cape Town"; rm'], 'place'], 'no phone' => [['phone' => '12'], 'phone'],
]);

it('is only for a super admin', function (): void {
    hqMember('hq-finance', '0820000003');
    ($this->as)('0820000003')->get('/hq/cell-plans')->assertForbidden();
    ($this->as)('0820000003')->post('/hq/cell-plans', $this->said)->assertForbidden();
});

it('is fetched by the new server, which keeps its mark and refuses half an answer', function (): void {
    $code = ($this->allow)(($this->make)());
    $path = tempnam(sys_get_temp_dir(), 'cell');
    $file = new SetupFile($path);
    $whole = true;
    Http::fake(function (Request $r) use (&$whole) {
        $answer = $this->postJson('/api/cells/plan', $r->data());

        return Http::response($whole ? $answer->getContent() : '{"plan":{"cell":"za-2"}}', $answer->getStatusCode());
    });

    try {
        $said = app(PlanFetch::class)->ask('https://first.example', $code, $file);
        expect($said)->toMatchArray(['cell' => 'za-2', 'country' => 'ZA', 'place' => 'Cape Town, South Africa', 'person' => 'Zanele Dube', 'test' => false, 'secret' => Cell::query()->sole()->secret])->and($said['other'])->toStartWith('za-1|');
        // The same server, started again. Then a server that has not its mark.
        expect(app(PlanFetch::class)->ask('https://first.example', $code, new SetupFile($path))['cell'])->toBe('za-2');
        file_put_contents($path, '');
        expect(fn () => app(PlanFetch::class)->ask('https://first.example', $code, new SetupFile($path)))->toThrow(RuntimeException::class, 'does not know this code')
            ->and(fn () => app(PlanFetch::class)->ask('https://first.example/x', $code, $file))->toThrow(RuntimeException::class)
            ->and(fn () => app(PlanFetch::class)->ask('https://first.example', 'abc', $file))->toThrow(RuntimeException::class, 'CELL_CODE');
        $whole = false;
        expect(fn () => app(PlanFetch::class)->ask('https://first.example', $code, $file))->toThrow(RuntimeException::class, 'not whole');
        app()->detectEnvironment(fn (): string => 'production');
        expect(fn () => app(PlanFetch::class)->ask('http://first.example', $code, $file))->toThrow(RuntimeException::class, 'https');
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
        @unlink($path);
    }
});

it('counts whole cells, so one centre too many costs a new one', function (): void {
    expect(CellGrowth::at(1_000, 1_000, 500_000.0, 200.0))->toBe(['cells' => 1, 'month' => 700_000, 'perCentre' => 700])
        ->and(CellGrowth::at(1_001, 1_000, 500_000.0, 200.0))->toBe(['cells' => 2, 'month' => 1_200_200, 'perCentre' => 1_199])
        ->and(CellGrowth::at(10_000, 1_000, 500_000.0, 200.0)['perCentre'])->toBe(700);
});

it('shows what ten thousand centres need, and says which prices are missing', function (): void {
    config(['platform.cell_room' => 1000]);
    $page = fn (string $to = ''): array => ($this->as)()->get("/hq/cell-plans{$to}")->assertOk()->viewData('page')['props']['page'];
    expect($page())->toMatchArray(['to' => 10_000, 'chart' => null])->and($page()['aim'])->toBe(['cells' => 10, 'month' => null, 'perCentre' => null]);
    CellSize::query()->create(['day' => '2027-10-06', 'centres' => 100, 'database_bytes' => 10 * 1_073_741_824, 'file_bytes' => 0, 'messages' => 0, 'packages' => ['centre' => ['centres' => 100, 'patients' => 1000, 'messages' => 0]], 'tables' => []]);

    foreach (['servers' => 400_000, 'database' => 100_000, 'db_gb' => 500] as $key => $cents) {
        DB::table('hosting_numbers')->insert(['key' => $key, 'value' => $cents, 'source' => 'Made up', 'by' => 'Test', 'created_at' => now()]);
    }

    // 10 GB for 100 centres at R5 is 50 cents each. Ten cells at R5 000.
    expect($page()['aim'])->toBe(['cells' => 10, 'month' => 5_500_000, 'perCentre' => 550])->and($page()['missing'])->toContain('1 GB of files')->and($page('?to=1000')['aim']['cells'])->toBe(1);
    ($this->as)()->get('/hq/cell-plans?to=7')->assertSessionHasErrors('to');
});
