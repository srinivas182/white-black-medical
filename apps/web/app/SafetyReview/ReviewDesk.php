<?php

declare(strict_types=1);

namespace App\SafetyReview;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use App\Scripts\ScriptCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Whoever builds something does not see what he did not think of. So somebody from outside looks, writes down what is not safe,
 * and only this person, or another one from outside, says that it is good now. We can repair and explain. We cannot close it.
 */
final readonly class ReviewDesk
{
    public function __construct(private ReviewRules $rules, private ThreatBook $threats, private ScriptCode $codes, private ActivityLog $log) {}

    /**
     * @param  array{kind: 'care'|'security', name: string, company: string, work: string, scope: string, days: int}  $said
     * @return array{link: string, code: string, name: string} Shown once. We keep only prints of them
     */
    public function invite(array $said, HqMember $me): array
    {
        [$token, $code] = [bin2hex(random_bytes(20)), $this->codes->fresh()];
        SafetyReview::create(['kind' => $said['kind'], 'name' => $said['name'], 'company' => $said['company'], 'work' => $said['work'], 'scope' => $said['scope'], 'until' => Country::here()->today()->addDays($said['days'])->toDateString(), 'link_print' => self::print('link', $token), 'code_print' => self::print('code', $code), 'made_by' => $me->id, 'made_name' => $me->name]);
        $this->log->hq($me, 'review.invited', ['name' => $said['name']]);

        return ['link' => route('reviewer.enter', $token), 'code' => substr($code, 0, 5).'-'.substr($code, 5), 'name' => $said['name']];
    }

    public function stop(string $id, HqMember $me): void
    {
        $of = SafetyReview::query()->whereNull('stopped_at')->findOrFail($id);
        $of->update(['stopped_at' => now()]);
        $this->log->hq($me, 'review.stopped', ['name' => $of->name]);
    }

    /** @param  array{kind: 'care'|'security', area: string, weight: 'serious'|'middle'|'small', title: string, words: string, threat: ?int, key: string}  $said */
    public function found(array $said, SafetyReview|HqMember $by): void
    {
        $said['threat'] !== null && $this->threats->one($said['threat']) === null && throw new Refusal('This number does not stand in the list of dangers.');
        DB::transaction(function () use ($said, $by): void {
            DB::select("select pg_advisory_xact_lock(hashtext('safety-review'))");

            if (ReviewPoint::query()->where('key', $said['key'])->exists()) {
                return;
            }

            ReviewPoint::create([...$said, 'review_id' => $by instanceof SafetyReview ? $by->id : null, 'made_by' => $by instanceof HqMember ? $by->id : null, 'made_name' => $by->name]);
            $by instanceof HqMember && $this->log->hq($by, 'review.found', ['title' => $said['title']]);
        });
    }

    /** What was changed, and what shows it. From now on it waits for somebody else to look. */
    public function fixed(string $id, string $words, string $proof, string $key, HqMember $me): void
    {
        $this->write($id, ['open', 'kept'], $key, ['kind' => 'fixed', 'words' => $words, 'proof' => $proof, 'made_by' => $me->id, 'made_name' => $me->name], fn (): null => null);
        $this->log->hq($me, 'review.fixed', ['number' => (string) ReviewPoint::query()->whereKey($id)->value('number')]);
    }

    /** We live with it for a time, with a reason. Never with something serious. */
    public function keep(string $id, string $words, string $until, string $key, HqMember $me): void
    {
        $today = Country::here()->today();
        ($until <= $today->toDateString() || $until > $today->addDays($this->rules->number('keepMost'))->toDateString()) && throw new Refusal("Choose a day in the next {$this->rules->number('keepMost')} days.");
        $this->write($id, ['open'], $key, ['kind' => 'keep', 'words' => $words, 'until' => $until, 'made_by' => $me->id, 'made_name' => $me->name], fn (ReviewPoint $p) => $p->weight === 'serious' ? throw new Refusal('Nobody lives with something serious. Repair it.') : null);
        $this->log->hq($me, 'review.kept', ['number' => (string) ReviewPoint::query()->whereKey($id)->value('number')]);
    }

    /** Is it good now? What somebody from outside has found, only somebody from outside can close. Our own needs a second person. */
    public function judge(string $id, bool $good, string $words, string $key, SafetyReview|HqMember $by): void
    {
        $outside = $by instanceof SafetyReview;
        $this->write($id, ['fixed'], $key, ['kind' => $good ? 'good' : 'back', 'words' => $words, 'review_id' => $outside ? $by->id : null, 'made_by' => $outside ? null : $by->id, 'made_name' => $by->name], function (ReviewPoint $p) use ($outside, $by): void {
            if ($outside) {
                $p->kind === $by->kind || throw new Refusal('This is about something else than your review.');

                return;
            }

            $p->review_id === null || throw new Refusal('Somebody from outside has found this. Only somebody from outside can say that it is good now.');
            $p->lines->last()?->made_by === $by->id && throw new Refusal('You have repaired it yourself. Somebody else has to look.');
        });
        $outside || $this->log->hq($by, 'review.judged', ['number' => (string) ReviewPoint::query()->whereKey($id)->value('number')]);
    }

    /* ---------- The door for the person from outside ---------- */

    /** The link leaves the address at once. It opens nothing yet. */
    public function enter(Request $request, string $token): void
    {
        $request->session()->forget(['reviewer', 'reviewer_at']);
        $request->session()->put('reviewer_at', self::print('link', $token));
    }

    public function open(Request $request, string $code): void
    {
        $at = $request->session()->get('reviewer_at');
        $of = DB::transaction(function () use ($at, $code): ?SafetyReview {
            $r = is_string($at) ? SafetyReview::query()->where('link_print', $at)->lockForUpdate()->first() : null;

            if ($r === null || ! $this->isOpen($r)) {
                return null;
            }

            $fits = hash_equals($r->code_print, self::print('code', $code));
            $tries = $fits ? 0 : $r->tries + 1;
            $r->update(['tries' => $tries, ...($tries >= $this->rules->number('tries') ? ['stopped_at' => now()] : [])]);

            return $fits ? $r : null;
        });
        $of ?? throw new Refusal('The code does not fit to this link, or the page is not open now. After 5 wrong codes it closes. Then ask the person who sent it.');
        $request->session()->regenerate();
        $request->session()->put('reviewer', ['id' => $of->id, 'until' => now()->addMinutes($this->rules->number('openMinutes'))->getTimestamp()]);
    }

    public function close(Request $request): void
    {
        $request->session()->forget(['reviewer', 'reviewer_at']);
    }

    /** Asked each time, so a stop counts at once. */
    public function who(Request $request): ?SafetyReview
    {
        $open = $request->session()->get('reviewer');
        $r = is_array($open) && $open['until'] > now()->getTimestamp() ? SafetyReview::query()->whereKey($open['id'])->first() : null;

        return $r !== null && $this->isOpen($r) ? $r : null;
    }

    public function free(SafetyReview $r): void
    {
        $r->free_at !== null || $r->update(['free_at' => now()]);
    }

    /** Only the person from outside can say it. The page stays open until its day, to look at what was repaired. */
    public function finish(SafetyReview $r, string $verdict): void
    {
        $r->finished_at === null || throw new Refusal('You have finished already. You can still look at what was repaired.');
        $r->update(['finished_at' => now(), 'verdict' => $verdict]);
    }

    /* ---------- For the page Launch ---------- */

    /** Somebody from outside has looked at the safety of care within a year, and has said so. */
    public function isReviewed(): bool
    {
        return SafetyReview::query()->where('kind', 'care')->whereNotNull('free_at')->where('finished_at', '>', now()->subDays($this->rules->number('freshDays')))->exists();
    }

    /** Also what is repaired counts until somebody else has looked. */
    public function hasSerious(): bool
    {
        $today = Country::here()->today()->toDateString();

        return ReviewPoint::query()->with('lines')->where('weight', 'serious')->get()->contains(fn (ReviewPoint $p): bool => $p->state($today) !== 'closed');
    }

    private function isOpen(SafetyReview $r): bool
    {
        return $r->stopped_at === null && $r->until >= Country::here()->today()->toDateString();
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $line
     * @param  callable(ReviewPoint): mixed  $may
     */
    private function write(string $id, array $from, string $key, array $line, callable $may): void
    {
        DB::transaction(function () use ($id, $from, $key, $line, $may): void {
            DB::select("select pg_advisory_xact_lock(hashtext('safety-review'))");

            if (ReviewLine::query()->where('key', $key)->exists()) {
                return;
            }

            $p = ReviewPoint::query()->with('lines')->findOrFail($id);
            in_array($p->state(Country::here()->today()->toDateString()), $from, true) || throw new Refusal('Somebody has written something about this point just now. Load the page again.');
            $may($p);
            ReviewLine::create([...$line, 'point_id' => $p->id, 'key' => $key]);
        });
    }

    private static function print(string $what, string $words): string
    {
        return hash_hmac('sha256', "review-{$what}:{$words}", config()->string('app.key'));
    }
}
