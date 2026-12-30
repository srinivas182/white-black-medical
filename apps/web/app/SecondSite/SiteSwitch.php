<?php

declare(strict_types=1);

namespace App\SecondSite;

use App\Centres\Centre;
use App\Country\Country;
use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Messages\SendMessage;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/** From "it waits" to "it works". Only by hand, by two people, on the second site itself. No page can start it. */
final readonly class SiteSwitch
{
    /** Seconds that we wait for the last lines of a site that has stopped in order. */
    private const int CATCH_UP = 60;

    public function __construct(private SiteBook $book, private SiteTalk $talk, private SiteGate $gate, private SiteCheck $check, private SiteRules $rules, private TwoPeople $people, private CentreContext $context) {}

    /**
     * @param  array{string, string}  $phones
     * @param  Closure(): array{string, string}  $codes  Asked only when everything else is right
     * @param  string  $off  Who turned the first site off, and how
     * @param  Closure(string): void  $tell
     * @return array{kind: string, seconds: float}
     */
    public function run(array $phones, Closure $codes, string $off, bool $promoted, Closure $tell): array
    {
        $from = microtime(true);
        SiteTalk::paired() || throw new Refusal('This cell has no second site.');
        $follows = $this->book->follows();

        if (! $follows && ! $promoted) {
            throw new Refusal($this->gate->look() === 'writes' ? 'This site works already. The switch is started on the other one.' : 'This database does not follow. Has the hosting turned it already? Then start again with --promoted.');
        }

        // Also after the hosting has turned it: a database that never was a copy of the first site may not take over.
        $term = $this->book->term();
        $term !== null && $term->site !== config()->string('platform.site') || throw new Refusal('This database has never followed the other site.');

        foreach ($this->check->look()['looks'] as $look) {
            if ($look['hard'] && ! $look['ok'] && ! ($promoted && $look['key'] === 'follows')) {
                throw new Refusal("{$this->rules->checks[$look['key']]['title']}: no. {$look['words']}. {$this->rules->checks[$look['key']]['todo']}");
            }

            $look['ok'] || $tell("Look at this later. {$this->rules->checks[$look['key']]['title']}: {$look['words']}");
        }

        $promoted || $this->book->mayPromote() || throw new Refusal($this->rules->checks['takes']['todo']);
        $said = $this->talk->ask();
        // Silent does not mean off. Only a person can know that.
        $said === null && mb_strlen(trim($off)) < 10 && throw new Refusal('The first site does not answer. Turn it off at the hosting, so that it cannot come back by itself. Then say who did it and how: --off="…"');
        $said !== null && $said['term'] > $term->term && throw new Refusal('The other site is further than this one. Do not switch.');
        $two = $this->people->check($phones, $codes());
        $position = $said === null ? null : ($said['role'] === 'writes' ? $this->talk->askToStop($term->term + 1) : $said['position']);
        // It answered before, and now it does not say that it has stopped. Then it may still write.
        $said !== null && $position === null && mb_strlen(trim($off)) < 10 && throw new Refusal('The first site did not say that it has stopped. Turn it off at the hosting, and say it with --off="…"');
        $position === null || $tell('The first site has stopped');

        if ($position !== null && $follows) {
            $until = microtime(true) + self::CATCH_UP;

            while ($this->book->position() < $position) {
                microtime(true) < $until || throw new Refusal('The last lines of the first site do not arrive. Nothing was switched here. To go on over there: site:go');
                Sleep::for(200)->milliseconds();
            }

            $tell('Everything has arrived');
        }

        $last = $this->book->lastLine();
        $follows && ($this->book->promote() || throw new Refusal('The database did not turn in a minute. Look at it at the hosting.'));
        $this->book->mayWrite();
        $kind = $position !== null && $follows ? 'planned' : 'forced';
        $this->book->write($term->term + 1, $kind, $two['names'], $kind === 'planned' ? 'The first site stopped in order. Nothing is missing' : trim($off), $last);
        $this->people->remember($two['used']);
        Cache::forget('site:closed');
        Cache::put('site:permit', true, $this->rules->permitSeconds);
        $tell('This site works now');

        if ($kind === 'forced') {
            $tell('The last work from the first site is of '.($last === null ? 'an unknown time' : $last->copy()->setTimezone(Country::zone())->format('H:i:s')).'. What came after it is missing');
        }

        $tell("{$this->again()} waiting messages are on their way again");

        return ['kind' => $kind, 'seconds' => round(microtime(true) - $from, 1)];
    }

    /**
     * The first site was away and the other one does not answer. Two people say that the other one has not taken over.
     *
     * @param  array{string, string}  $phones
     * @param  Closure(): array{string, string}  $codes
     */
    public function go(array $phones, Closure $codes, string $why): void
    {
        $state = $this->gate->look();
        $state === 'writes' && throw new Refusal('This site works already.');
        in_array($state, ['unsure', 'stopped'], true) || throw new Refusal(SiteGate::WORDS[$state].'. It cannot go on. See docs/second-site.md');
        $said = $this->talk->ask();
        $said !== null && $said['term'] > ($this->book->term()->term ?? 0) && throw new Refusal('The other site has taken over. This one has to follow it now.');
        $said === null && mb_strlen(trim($why)) < 10 && throw new Refusal('The other site does not answer. Look there if it has taken over. Then say who looked: --why="…"');
        $two = $this->people->check($phones, $codes());
        $this->book->mayWrite();
        $this->book->write(($this->book->term()->term ?? 0) + 1, 'again', $two['names'], trim($why) === '' ? 'The other site has not taken over' : trim($why));
        $this->people->remember($two['used']);
        Cache::forget('site:closed');
        Cache::put('site:permit', true, $this->rules->permitSeconds);
    }

    /** What waited in the memory of the first site is gone with it. The messages themselves stand in the database. */
    private function again(): int
    {
        $n = 0;
        $send = function (?string $centre, string $id) use (&$n): void {
            SendMessage::dispatch($centre, $id);
            $n++;
        };
        HqMessage::query()->where('state', 'waiting')->where('created_at', '>', now()->subDay())->pluck('id')->each(fn (mixed $id) => $send(null, (string) $id));

        foreach (Centre::query()->pluck('id') as $centre) {
            $rows = $this->context->run((string) $centre, fn (): array => CentreMessage::query()->where('state', 'waiting')->where('created_at', '>', now()->subDays(2))->get(['id', 'send_after'])->all());

            foreach ($rows as $row) {
                SendMessage::dispatch((string) $centre, $row->id)->delay($row->send_after);
                $n++;
            }
        }

        return $n;
    }
}
