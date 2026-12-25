<?php

declare(strict_types=1);

namespace App\Talks;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Identity\Phone;
use App\Identity\SignInCodes;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A doctor elsewhere, without an account. Three things have to fit: the link, the own registration number,
 * and a code on the phone that was given. Then one question is open, for half an hour at a time.
 */
final readonly class TalkDoor
{
    private const int TRIES = 5;

    public function __construct(private CentreContext $context, private TalkRules $rules, private SignInCodes $codes, private Updates $updates) {}

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', "talk:{$code}", config()->string('app.key'));
    }

    /** The link alone opens nothing. It is kept in this browser, and leaves the address. */
    public function enter(Request $request, string $code): void
    {
        $found = DB::table('talk_links')->where('fingerprint', self::fingerprint($code))->where('ends_at', '>', now())->first();
        $request->session()->forget('talk');
        $found === null || $request->session()->put('talk', ['centre' => (string) $found->for_centre_id, 'guest' => (string) $found->talk_guest_id, 'link' => self::fingerprint($code), 'step' => 'number', 'until' => 0]);
    }

    /** @return 'none'|'number'|'code'|'open' */
    public function step(Request $request): string
    {
        $door = $this->door($request);

        return match (true) {
            $door === null => 'none',
            $door['step'] === 'open' && $door['until'] < now()->getTimestamp() => 'number',
            default => $door['step'],
        };
    }

    /** @return array{to: string, test: ?string} */
    public function number(Request $request, string $number): array
    {
        $door = $this->door($request) ?? throw new Refusal('This link does not work any more. Ask for a new one.');
        $limit = "talk:{$door['guest']}";
        RateLimiter::tooManyAttempts($limit, self::TRIES) && throw new Refusal('Too many tries. Wait one hour, or call the doctor who asks.');
        RateLimiter::hit($limit, 3600);
        $phone = $this->within($door, fn (TalkGuest $guest): string => hash_equals((string) ($guest->details['number'] ?? ''), TalkRules::plain($number)) ? (string) ($guest->details['phone'] ?? '') : '');
        $phone === null && throw new Refusal('This question is not open any more.');
        $phone === '' && throw new Refusal('This number does not fit. Type your own registration number.');
        $to = Phone::from($phone);
        $test = $this->codes->send($to);
        $request->session()->put('talk', [...$door, 'step' => 'code', 'to' => $to->masked()]);

        return ['to' => $to->masked(), 'test' => $test];
    }

    public function code(Request $request, string $code): void
    {
        $door = $this->door($request) ?? throw new Refusal('This link does not work any more. Ask for a new one.');
        $door['step'] === 'code' || throw new Refusal('Type your registration number first.');
        $phone = $this->within($door, fn (TalkGuest $guest): string => (string) ($guest->details['phone'] ?? '')) ?? throw new Refusal('This question is not open any more.');
        $this->codes->check(Phone::from($phone), $code) || throw new Refusal('This code does not fit, or it is too old.');
        RateLimiter::clear("talk:{$door['guest']}");
        $request->session()->regenerate();
        $request->session()->put('talk', [...$door, 'step' => 'open', 'until' => $this->until()]);
        $this->within($door, function (TalkGuest $guest): bool {
            $guest->opened_at ?? $guest->update(['opened_at' => now()]);
            app(ActivityLog::class)->centre(null, 'talk.opened', ['person' => $guest->talk->patient->name(), 'doctor' => $guest->name()], actor: "{$guest->name()}, from outside", patientId: $guest->talk->patient_id);

            return true;
        });
    }

    /**
     * @template T
     *
     * @param  Closure(TalkGuest, Centre): T  $work
     * @return ?T Null: it is not open
     */
    public function inside(Request $request, Closure $work): mixed
    {
        if ($this->step($request) !== 'open') {
            return null;
        }

        /** @var array{centre: string, guest: string, link: string, step: string, until: int} $door */
        $door = $this->door($request);
        $request->session()->put('talk', [...$door, 'until' => $this->until()]);

        return $this->within($door, $work);
    }

    private function until(): int
    {
        return now()->addMinutes($this->rules->number('doorMinutes'))->getTimestamp();
    }

    /** @return ?array{centre: string, guest: string, link: string, step: 'number'|'code'|'open', until: int} */
    private function door(Request $request): ?array
    {
        /** @var ?array{centre: string, guest: string, link: string, step: 'number'|'code'|'open', until: int} $door */
        $door = $request->session()->get('talk');

        return $door;
    }

    /**
     * @template T
     *
     * @param  array{centre: string, guest: string, link: string}  $door
     * @param  Closure(TalkGuest, Centre): T  $work
     * @return ?T
     */
    private function within(array $door, Closure $work): mixed
    {
        // Looked up each time: a new link, a stop or the end of the talk closes every open page.
        if (! DB::table('talk_links')->where(['fingerprint' => $door['link'], 'talk_guest_id' => $door['guest']])->where('ends_at', '>', now())->exists()) {
            return null;
        }

        $centre = Centre::query()->where('status', 'active')->find($door['centre']);

        return $centre === null || ! $this->updates->has(TalkDesk::UPDATE, $centre) ? null : $this->context->run($centre->id, function () use ($door, $centre, $work): mixed {
            $guest = TalkGuest::query()->with(['talk.patient', 'talk.asker'])->find($door['guest']);

            return $guest === null || ! $guest->mayLook() ? null : $work($guest, $centre);
        });
    }
}
