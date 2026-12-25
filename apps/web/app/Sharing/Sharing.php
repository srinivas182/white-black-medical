<?php

declare(strict_types=1);

namespace App\Sharing;

use App\Centres\Centre;
use App\Identity\Account;
use App\Identity\Person;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The side of the patient: say yes, say no, stop. */
final readonly class Sharing
{
    public function __construct(private ShareRules $rules, private AccountEvents $events) {}

    /**
     * A yes. The code is shown once and only its fingerprint is kept.
     *
     * @param  list<string>  $shows
     * @param  list<string>  $hides
     * @return array{share: Share, code: string}
     */
    public function yes(Account $account, string $personId, array $shows, array $hides, int $hours, bool $agreed, ?string $questionId = null): array
    {
        $person = $account->people()->findOrFail($personId);

        if ($person->relation !== 'self' && $person->isAdult() && ! $agreed) {
            throw new Refusal("{$person->first_name} is an adult. Ask first, and then tick that you asked.");
        }

        $code = str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
        $share = DB::transaction(function () use ($account, $person, $shows, $hides, $hours, $questionId, $code): Share {
            // One code at a time: two on the table get mixed up.
            Share::query()->where(['account_id' => $account->id, 'state' => 'ready'])->update(['state' => 'ended', 'code' => null]);
            $share = $questionId === null ? new Share(['account_id' => $account->id, 'person_id' => $person->id]) : Share::query()->where(['account_id' => $account->id, 'person_id' => $person->id])->lockForUpdate()->findOrFail($questionId);

            if ($questionId !== null && $share->now() !== 'asked') {
                throw new Refusal('This question is answered or too old. Ask the centre to send it again.');
            }

            $share->fill(['state' => 'ready', 'shows' => $shows, 'hides' => $hides, 'hours' => $hours, 'code' => self::fingerprint($code), 'code_ends_at' => now()->addMinutes($this->rules->minutes)])->save();

            return $share;
        });
        $this->events->add($account, 'share_code', ['person' => $person->first_name]);

        return ['share' => $share, 'code' => $code];
    }

    public function no(Account $account, string $id): void
    {
        $share = Share::query()->where('account_id', $account->id)->findOrFail($id);

        if ($share->state === 'asked') {
            $share->update(['state' => 'refused']);
            $this->events->add($account, 'share_no', ['centre' => Centre::query()->find($share->for_centre_id)->name ?? '']);
        }
    }

    public function stop(Account $account, string $id): void
    {
        $share = Share::query()->where('account_id', $account->id)->findOrFail($id);

        if (in_array($share->now(), ['ready', 'open'], true)) {
            self::end(Share::query()->whereKey($share->id));
            $this->events->add($account, 'share_stopped', ['person' => $share->person->first_name]);
        }
    }

    /** When it is not sure any more who this person is, or whose phone it is. */
    public function stopAll(Account $account, ?Person $only = null): void
    {
        self::end(Share::query()->where('account_id', $account->id)->when($only, fn ($q, Person $p) => $q->where('person_id', $p->id)));
    }

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', 'share:'.(preg_replace('/\D/', '', $code) ?? ''), config()->string('app.key'));
    }

    /** @param  Builder<Share>  $shares */
    private static function end(Builder $shares): void
    {
        $shares->whereIn('state', ['asked', 'ready', 'open'])->update(['state' => 'ended', 'code' => null, 'ends_at' => now()]);
    }
}
