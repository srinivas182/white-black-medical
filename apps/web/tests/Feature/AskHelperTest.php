<?php

declare(strict_types=1);

use App\Ask\SiteAnswers;
use App\Connections\HqConnection;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const HELPER_BOSS = '0820000021';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    Cache::flush();
    Http::preventStrayRequests();
    $this->connect = fn (array $keys = ['key' => 'made-up-key', 'most' => '']): HqConnection => HqConnection::query()->updateOrCreate(['kind' => 'site'], ['service' => 'claude', 'keys' => $keys, 'active' => true, 'test_ok' => true, 'tested_at' => now()]);
    $this->says = fn (string $words, string $end = 'end_turn') => Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => $end, 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => $words]]])]);
    $this->question = fn (string $words): ?string => $this->postJson('/ask/help', ['words' => $words])->assertOk()->json('answer');
});

it('is off without a key, and the page says so', function (): void {
    Http::fake();
    expect($this->getJson('/ask/site')->json('helper'))->toBeFalse()->and(($this->question)('Can I use it on an island?'))->toBeNull();
    Http::assertNothingSent();
});

it('sends only our public words and the cleaned question, and asks the same question once', function (): void {
    ($this->connect)();
    ($this->says)('Yes. It works on the phones and computers you already have.');
    expect($this->getJson('/ask/site')->json('helper'))->toBeTrue();
    expect(($this->question)('Does it work on my old phone 0821234567, mail me at me@home.test?'))->toStartWith('Yes.')->and(($this->question)('does it work on my old phone mail me at'))->toStartWith('Yes.');
    Http::assertSentCount(1);
    Http::assertSent(function (Request $r): bool {
        $all = $r->body();

        return $r['model'] === 'claude-haiku-5-5' && $r->hasHeader('x-api-key', 'made-up-key') && ! str_contains($all, '1234567') && ! str_contains($all, 'home.test') && str_contains($r['system'][0]['text'], 'Package ') && ! array_key_exists('temperature', $r->data());
    });
    expect(DB::table('ask_helps')->value('times'))->toBe(2);
});

it('never shows an invented number, a link or half an answer', function (string $words, string $end): void {
    ($this->connect)();
    ($this->says)($words, $end);
    expect(($this->question)('What does the special deal cost?'))->toBeNull()->and(DB::table('ask_misses')->count())->toBe(1);
})->with([['It costs R12 345 only.', 'end_turn'], ['You save 37% each month.', 'end_turn'], ['Look at https://elsewhere.test', 'end_turn'], ['NO ANSWER', 'end_turn'], ['Yes, and the', 'max_tokens'], ['', 'refusal']]);

it('keeps a real price of ours', function (): void {
    expect(SiteAnswers::isInBook('A doctor alone pays R499.', 'Package Solo GP: R499,00 per doctor'))->toBeFalse()
        ->and(SiteAnswers::isInBook('It costs R2 999 per site.', 'Package: R2 999 per site'))->toBeTrue()->and(SiteAnswers::isInBook('There is no fee.', ''))->toBeTrue();
});

it('sends nothing when somebody writes about an illness, or when the month is used up', function (): void {
    ($this->connect)(['key' => 'made-up-key', 'most' => '1']);
    ($this->says)('Yes.');
    expect(($this->question)('I have pain in my chest'))->toBeNull();
    Http::assertNothingSent();
    expect(($this->question)('Does it speak isiZulu?'))->toBe('Yes.')->and(($this->question)('Does it speak French?'))->toBeNull()->and(($this->question)('Does it speak isiZulu?'))->toBe('Yes.');
    Http::assertSentCount(1);
});

it('helps with a person when the service is down, and shows HQ what was asked, without the key', function (): void {
    ($this->connect)();
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'x'], 529)]);
    expect(($this->question)('Does it speak isiZulu?'))->toBeNull()->and(DB::table('ask_helps')->count())->toBe(0);
    hqMember('hq-super-admin', HELPER_BOSS);
    $props = at($this, HELPER_BOSS)->get('/hq/questions')->assertOk()->original->getData()['page']['props'];
    expect($props['helper'])->toMatchArray(['on' => true, 'used' => 0, 'most' => 1000])->and(json_encode($props))->not->toContain('made-up-key');
});
