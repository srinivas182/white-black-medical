<?php

declare(strict_types=1);

namespace App\Claims;

use App\Bills\BillLine;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\ClaimStart\OwnChecks;
use App\Patients\Patient;
use App\Prices\Money;
use App\StayClaims\StayClaimBook;
use App\StayClaims\StayClaimCheck;
use App\StayClaims\StayClaimDesk;
use App\StayClaims\StayCode;
use App\StayFinal\StayFinal;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Looks at claims before they leave. It never chooses a code, and it never says which code pays more. */
final readonly class ClaimCheck
{
    public function __construct(private ClaimRules $rules, private CodeBook $codes, private ClaimNumbers $numbers, private OwnChecks $own) {}

    /**
     * @param  Collection<int, Claim>  $claims
     * @return array<string, list<array{key: string, about: string}>> By claim
     */
    public function of(Collection $claims, string $today): array
    {
        EloquentCollection::make($claims->all())->loadMissing(['bill.lines', 'bill.payments']);
        $patients = self::patients($claims);
        $people = ClaimPerson::query()->whereIn('patient_id', array_map(fn (Patient $p): string => $p->id, $patients))->get()->keyBy('patient_id');
        $answers = BenefitCheck::query()->whereIn('patient_id', array_map(fn (Patient $p): string => $p->id, $patients))->where('day', '>=', Carbon::parse($claims->min('day') ?? $today)->subDays($this->rules->checkDays)->toDateString())->orderByDesc('id')->get()->groupBy('patient_id');
        $services = ClaimService::query()->get()->keyBy('service_id');
        $numbers = $this->numbers->of(array_values(array_filter(array_unique($claims->map(fn (Claim $c): string => (string) $c->person_id)->all()))));
        $list = $this->codes->look(array_values($claims->flatMap(fn (Claim $c): array => array_column($c->codes ?? [], 'code'))->unique()->all()));
        $doubles = $this->doubles($claims);
        $centre = Centre::query()->find(app(CentreContext::class)->requireCentreId());
        $limits = $centre !== null && app(CodeHints::class)->on($centre);
        $checks = $this->own->active($centre);
        $stays = $centre !== null && app(StayClaimDesk::class)->on($centre) ? app(StayClaimBook::class)->finals(array_values($claims->pluck('bill_id')->all())) : new Collection;
        $stayCodes = $stays->isEmpty() ? new Collection : StayCode::query()->pluck('code', 'item_id');
        $found = [];

        foreach ($claims as $c) {
            $stay = $stays->get($c->bill_id);
            $problems = [];
            $add = function (string $key, string $about = '') use (&$problems): void {
                $problems[] = ['key' => $key, 'about' => $about];
            };
            $patient = $patients[$c->patient_id];
            $this->codeProblems($c, $list, $stay, $add);
            $limits && $this->limitProblems($c, $list ?? [], $patient, $add);
            $this->billProblems($c, $services, $numbers, $doubles[$c->id] ?? [], $stay === null ? null : $stayCodes, $add);
            $stay === null || $centre === null || app(StayClaimCheck::class)->look($c, $stay, $centre, $add);
            $this->memberProblems($c, $patient, $people->get($patient->id), $this->near($c, $answers->get($patient->id, new Collection)), $add);
            $end = $c->back_until ?? $c->until;
            $days = (int) Carbon::parse($today)->diffInDays(Carbon::parse($end), false);
            $days < 0 ? $add('late') : ($days <= $this->rules->soonDays && $add('soon'));
            $words = $this->own->warning($c, $checks, $today);
            $words === '' || $add('own', $words);
            $found[$c->id] = $problems;
        }

        return $found;
    }

    public function answer(Claim $c): ?BenefitCheck
    {
        return $this->near($c, BenefitCheck::query()->where('patient_id', self::patients(collect([$c]))[$c->patient_id]->id)->orderByDesc('id')->limit(50)->get());
    }

    /**
     * The file that counts now, also when two files were put together.
     *
     * @param  Collection<int, Claim>  $claims
     * @return array<string, Patient> By the patient of the claim
     */
    public static function patients(Collection $claims): array
    {
        $all = Patient::query()->withoutGlobalScope('real')->whereKey($claims->pluck('patient_id')->unique()->all())->get();
        $real = Patient::query()->whereKey($all->pluck('merged_into')->filter()->all())->get()->keyBy('id');

        return $all->mapWithKeys(fn (Patient $p): array => [$p->id => $real->get((string) $p->merged_into) ?? $p])->all();
    }

    /**
     * The last answer about this membership that is near enough to the day of the treatment.
     *
     * @param  Collection<int, BenefitCheck>  $answers  Newest first
     */
    private function near(Claim $c, Collection $answers): ?BenefitCheck
    {
        $aid = $c->bill->details['medicalAid'] ?? null;
        $from = Carbon::parse($c->day)->subDays($this->rules->checkDays)->toDateString();

        return $aid === null ? null : $answers->first(fn (BenefitCheck $b): bool => $b->day >= $from && $b->member === self::membership($aid));
    }

    /** @param  array{scheme: string, member: string, dependant?: string}  $aid */
    public static function membership(array $aid): string
    {
        return mb_strtolower(trim($aid['scheme'])).'|'.preg_replace('/\s+/', '', mb_strtolower($aid['member'])).'|'.ltrim(trim($aid['dependant'] ?? ''), '0');
    }

    /** @param  array<string, array{code: string, words: string, use: bool, first: bool, sex: string, from: ?int, to: ?int, start: string, end: string}>  $list */
    private function limitProblems(Claim $c, array $list, Patient $patient, callable $add): void
    {
        $age = (int) Carbon::parse($patient->birth_date)->diffInYears(Carbon::parse($c->day));

        foreach (array_column($c->codes ?? [], 'code') as $code) {
            $why = isset($list[$code]) ? CodeHints::unfit($list[$code], $patient->sex, $age, $c->day) : null;
            in_array($why, ['sex', 'age', 'day'], true) && $add("code_{$why}", $code);
        }
    }

    /** @param  ?array<string, array{code: string, words: string, use: bool, first: bool, sex: string, from: ?int, to: ?int, start: string, end: string}>  $list */
    private function codeProblems(Claim $c, ?array $list, ?StayFinal $stay, callable $add): void
    {
        $codes = array_column($c->codes ?? [], 'code');

        if ($c->person_id === null) {
            $add($stay === null ? 'no_person' : 'stay_doctor');
        }

        if ($codes === [] || $c->confirmed_at === null) {
            $add('no_codes');

            return;
        }

        if ($list === null) {
            $add('no_list');
        } else {
            foreach ($codes as $i => $code) {
                match (true) {
                    ! isset($list[$code]) => $add('code_unknown', $code),
                    ! $list[$code]['use'] => $add('code_use', $code),
                    $i === 0 && ! $list[$code]['first'] => $add('code_first', $code),
                    default => null,
                };
            }
        }

        if (array_filter($codes, fn (string $x): bool => $this->rules->is('injury', $x)) !== [] && array_filter($codes, fn (string $x): bool => $this->rules->is('cause', $x)) === []) {
            $add('code_cause');
        }
    }

    /**
     * @param  Collection<string, ClaimService>  $services
     * @param  array{centre: string, people: array<string, array{practice: string, registration: string}>}  $numbers
     * @param  list<string>  $doubles
     * @param  ?Collection<array-key, string>  $stayCodes  Only for the claim of a stay
     */
    private function billProblems(Claim $c, Collection $services, array $numbers, array $doubles, ?Collection $stayCodes, callable $add): void
    {
        $extra = $c->extra ?? ['auth' => '', 'authUntil' => null, 'referral' => ''];
        $lines = $c->bill->lines;

        foreach ($lines->unique('service_id') as $l) {
            ($stayCodes === null ? ($services->get($l->service_id)->code ?? '') : (string) $stayCodes->get($l->service_id)) === '' && $add($stayCodes === null ? 'service_code' : 'stay_code', $l->name);
        }

        $numbers['centre'] === '' && $add('centre_number');
        $mine = $c->person_id === null ? null : ($numbers['people'][$c->person_id] ?? null);
        $mine !== null && $mine['practice'] === '' && $mine['registration'] === '' && $add('person_number', (string) ($c->bill->details['doctor'] ?? ''));
        $needs = fn (string $what): bool => $lines->contains(fn (BillLine $l): bool => (bool) ($services->get($l->service_id)?->getAttribute($what)));

        if ($needs('auth') && $extra['auth'] === '') {
            $add('auth');
        } elseif ($extra['auth'] !== '' && $extra['authUntil'] !== null && $extra['authUntil'] < $c->day) {
            $add('auth_late');
        }

        $needs('referral') && $extra['referral'] === '' && $add('referral');
        $doubles === [] || $add('double', implode(', ', $doubles));
        [$theirs, $own] = $c->bill->payments->partition(fn (Payment $p): bool => $p->way === PayWay::MedicalAid)->map(fn (Collection $some): int => (int) $some->sum('amount_cents'))->all();
        $own > 0 && $add('paid', Money::text($own));
        $theirs > 0 && $add('aid_paid', Money::text($theirs));
        $c->visit_id === null && $stayCodes === null && $add('no_visit');
    }

    private function memberProblems(Claim $c, Patient $patient, ?ClaimPerson $person, ?BenefitCheck $answer, callable $add): void
    {
        $aid = $c->bill->details['medicalAid'] ?? null;

        if ($aid === null || trim((string) $aid['scheme']) === '' || trim((string) $aid['member']) === '') {
            $add('member');

            return;
        }

        $now = $patient->medical_aid;
        $now !== null && self::membership($now) !== self::membership($aid) && $add('changed', "{$now['scheme']}, {$now['member']}");
        trim((string) ($aid['dependant'] ?? '')) === '' && $add('dependant');
        ($person->member ?? '') === '' && $add('member_name');
        $person?->agreed === null ? $add('agree') : ($person->agreed || $add('said_no'));

        match (true) {
            $answer === null || $answer->way === 'card' || $answer->active === 'unknown' => $add('no_check'),
            $answer->active === 'no' => $add('not_active'),
            $answer->left_over === 'none' || $answer->left_over === 'part' || ($answer->cents !== null && $answer->cents < $c->bill->total_cents) => $add('low'),
            default => null,
        };
    }

    /**
     * The same service for the same patient on the same day, on another claim that still counts.
     *
     * @param  Collection<int, Claim>  $claims
     * @return array<string, list<string>>
     */
    private function doubles(Collection $claims): array
    {
        $near = Claim::query()->with('bill.lines')->whereIn('patient_id', $claims->pluck('patient_id')->unique()->all())->whereIn('day', $claims->pluck('day')->unique()->all())->whereNotIn('state', ['gone', 'closed'])->get();
        $found = [];

        foreach ($claims as $c) {
            $here = $c->bill->lines->pluck('service_id')->all();
            $same = $near->filter(fn (Claim $o): bool => $o->id !== $c->id && $o->patient_id === $c->patient_id && $o->day === $c->day)->flatMap(fn (Claim $o): Collection => $o->bill->lines->whereIn('service_id', $here)->map(fn (BillLine $l): string => "{$l->name}, bill {$o->bill->number}"));
            $found[$c->id] = array_values($same->unique()->all());
        }

        return $found;
    }
}
