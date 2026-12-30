<?php

declare(strict_types=1);

namespace App\SecondSite;

use Illuminate\Support\Facades\Cache;

/**
 * May this site work? Without a second site always yes. With one, exactly one of them.
 *
 * A site that was away asks the other one before it does anything. If nobody answers, it stands still and two people decide:
 * a site that waits costs minutes, two sites that write cost the truth.
 */
final readonly class SiteGate
{
    public const array WORDS = [
        'writes' => 'This site works', 'waits' => 'This is the second site. It follows and waits', 'taken' => 'The other site has taken over. This one has stopped',
        'stopped' => 'This site was told to stop', 'foreign' => 'This database is a copy of the other site', 'two' => 'Both sites say that they are the first one', 'unsure' => 'This site was away, and the other one does not answer',
    ];

    public function __construct(private SiteBook $book, private SiteTalk $talk, private SiteRules $rules) {}

    /** Asked for each page, so it looks into the memory first. */
    public function open(): bool
    {
        return ! SiteTalk::paired() || Cache::get('site:permit') === true || Cache::remember('site:closed', 5, $this->look(...)) === 'writes';
    }

    /**
     * Asks the database and the other site.
     *
     * @return key-of<self::WORDS>
     */
    public function look(): string
    {
        $state = $this->decide();
        $state === 'writes' ? Cache::put('site:permit', true, $this->rules->permitSeconds) : Cache::forget('site:permit');

        return $state;
    }

    /**
     * The other site has said something. If it is further, we stop at once.
     *
     * @param  array{term: int, role: string}  $said
     */
    public function hear(array $said): void
    {
        if ($said['term'] > ($this->book->term()->term ?? 0) && ! $this->book->follows() && ! $this->book->stopped()) {
            $this->stop();
        }
    }

    public function stop(): int
    {
        Cache::forget('site:permit');

        return $this->book->stop();
    }

    /** @return key-of<self::WORDS> */
    private function decide(): string
    {
        if ($this->book->follows()) {
            return 'waits';
        }

        if ($this->book->stopped()) {
            return 'stopped';
        }

        $own = $this->book->term();

        if ($own !== null && $own->site !== config()->string('platform.site')) {
            return 'foreign';
        }

        $said = $this->talk->ask();
        // Asking can take seconds, and the other one may have told us to stop meanwhile.
        if ($this->book->stopped()) {
            return 'stopped';
        }

        return match (true) {
            // It was here a moment ago, so nobody can have switched without turning us off.
            $said === null => Cache::get('site:permit') === true || $own === null ? 'writes' : 'unsure',
            $said['term'] > ($own->term ?? 0) => $this->taken(),
            $said['role'] === 'writes' && $said['term'] === ($own->term ?? 0) => 'two',
            default => $this->begin($own === null),
        };
    }

    /** @return 'taken' */
    private function taken(): string
    {
        $this->stop();

        return 'taken';
    }

    /** @return 'writes' */
    private function begin(bool $first): string
    {
        $first && $this->book->write(1, 'first', 'The program', 'The second site answered for the first time');

        return 'writes';
    }
}
