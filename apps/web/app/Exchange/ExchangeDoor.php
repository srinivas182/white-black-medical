<?php

declare(strict_types=1);

namespace App\Exchange;

use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Lab\LabResult;
use App\Lab\LabWork;
use App\Look\Looks;
use App\Notes\Note;
use App\Patients\Patient;
use App\Scripts\Prescription;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Where another system stands. First it shows its key and gets a short one for five minutes. With that it reads.
 * Every question is written down, also the ones that get no answer. The system, the yes and the last days are looked up each time, so a stop counts at once.
 *
 * @phpstan-type Reply array{status: int, body: array<string, mixed>}
 */
final readonly class ExchangeDoor
{
    public function __construct(private CentreContext $context, private ExchangeRules $rules, private FhirShapes $shapes) {}

    /** @return Reply */
    public function token(string $centreId, string $keyName, string $key, string $scope): array
    {
        $centre = $this->centre($centreId);
        $no = ['status' => 401, 'body' => ['error' => 'invalid_client', 'error_description' => 'This key does not fit.']];

        return $centre === null ? $no : $this->context->run($centre->id, function () use ($centre, $keyName, $key, $scope, $no): array {
            $system = app(ExchangeDesk::class)->on($centre) ? ExchangeSystem::query()->where('key_name', $keyName)->first() : null;

            // The same work for a name that does not exist.
            if (! hash_equals($system->key_print ?? str_repeat('0', 64), hash('sha256', $key)) || $system === null) {
                $system === null || $this->note($centre, $system, 'key', 'wrong key');

                return $no;
            }

            if ($system->now(app(ExchangeDesk::class)->today($centre)) !== 'on') {
                $this->note($centre, $system, 'key', 'stopped');

                return ['status' => 400, 'body' => ['error' => 'unauthorized_client', 'error_description' => 'The centre has stopped this access.']];
            }

            $types = $this->types($system, $scope);

            if ($types === []) {
                $this->note($centre, $system, 'key', 'asks for more');

                return ['status' => 400, 'body' => ['error' => 'invalid_scope', 'error_description' => 'This access does not cover what was asked for.']];
            }

            $short = bin2hex(random_bytes(32));
            $seconds = 60 * $this->rules->number('tokenMinutes');
            Cache::put($this->slot($short), ['centre' => $centre->id, 'system' => $system->id, 'print' => $system->key_print, 'types' => $types], $seconds);

            return ['status' => 200, 'body' => ['access_token' => $short, 'token_type' => 'bearer', 'expires_in' => $seconds, 'scope' => implode(' ', array_map(fn (string $t): string => "system/{$t}.rs", $types))]];
        });
    }

    /**
     * @param  array<string, mixed>  $ask  What stands behind the question mark
     * @return Reply
     */
    public function read(string $centreId, string $short, string $type, ?string $id, array $ask, string $address): array
    {
        $from = hrtime(true);
        /** @var ?array{centre: string, system: string, print: string, types: list<string>} $pass */
        $pass = $short === '' ? null : Cache::get($this->slot($short));
        $centre = $pass === null || $pass['centre'] !== $centreId ? null : $this->centre($centreId);

        if ($pass === null || $centre === null) {
            return $this->no(401, 'login', 'Ask for a new short key first.');
        }

        try {
            return $this->context->run($centre->id, function () use ($centre, $pass, $type, $id, $ask, $address, $from): array {
                $desk = app(ExchangeDesk::class);
                $system = $desk->on($centre) ? ExchangeSystem::query()->find($pass['system']) : null;

                if ($system === null || $system->key_print !== $pass['print'] || $system->now($desk->today($centre)) !== 'on') {
                    $system === null || $this->note($centre, $system, $type, 'stopped', $from);

                    return $this->no(401, 'login', 'The centre has stopped this access.');
                }

                if (! in_array($type, $pass['types'], true) || ! in_array($type, $this->types($system, ''), true)) {
                    $this->note($centre, $system, $type, 'not allowed', $from);

                    return $this->no(403, 'forbidden', 'This access does not cover this kind of data.');
                }

                return $type === 'Patient' ? $this->patients($centre, $system, $id, $ask, $address, $from) : $this->records($centre, $system, $type, $id, $ask, $address, $from);
            });
        } catch (Throwable $e) {
            report($e);
            $this->context->run($centre->id, fn () => ($system = ExchangeSystem::query()->find($pass['system'])) === null ? null : $this->note($centre, $system, $type, 'our mistake', $from));

            return $this->no(500, 'exception', 'Something went wrong here. Try again later.');
        }
    }

    /**
     * @param  array<string, mixed>  $ask
     * @return Reply
     */
    private function patients(Centre $centre, ExchangeSystem $system, ?string $id, array $ask, string $address, int $from): array
    {
        $odd = $this->odd($ask, ['_id', '_count', 'page', '_format']);

        if ($odd !== null) {
            return $this->wrong($centre, $system, 'Patient', $odd, $from);
        }

        $one = $id ?? (is_string($ask['_id'] ?? null) ? $ask['_id'] : null);
        $count = $this->many($ask);
        $after = is_string($ask['page'] ?? null) && Str::isUuid($ask['page']) ? $ask['page'] : null;
        $yeses = $one !== null && ! Str::isUuid($one) ? collect() : ExchangeYes::query()->where('system_id', $system->id)->whereNull('ended_at')->when($one !== null, fn ($q) => $q->whereKey($one))->when($after !== null, fn ($q) => $q->where('id', '>', $after))->orderBy('id')->limit($count + 1)->get()->toBase();
        $more = $yeses->count() > $count;
        $page = $yeses->take($count);
        $files = Patient::query()->whereKey($page->pluck('patient_id')->all())->get()->keyBy('id');
        [$desk, $book, $name, $found, $read] = [app(ExchangeDesk::class), app(FhirBook::class), app(Looks::class)->of($centre)->name(), [], []];

        foreach ($page as $yes) {
            $patient = $files->get($yes->patient_id);

            if ($patient !== null && $desk->closed($yes, $system, $patient, $desk->today($centre)) === null) {
                $found[] = $book->patient($yes, $patient, $name);
                $read[] = $yes->id;
            }
        }

        if ($id !== null && $found === []) {
            return $this->unknown($centre, $system, 'Patient', $from);
        }

        foreach ($read === [] ? [null] : $read as $yes) {
            $this->note($centre, $system, 'Patient', null, $from, $yes, $yes === null ? 0 : 1, $yes === ($read[0] ?? null));
        }

        return ['status' => 200, 'body' => $id !== null ? $found[0] : $this->shapes->bundle($address, $found, null, $this->link("{$address}/Patient", $ask), $more ? $this->link("{$address}/Patient", ['_count' => $count, 'page' => $page->last()?->id]) : null)];
    }

    /**
     * @param  array<string, mixed>  $ask
     * @return Reply
     */
    private function records(Centre $centre, ExchangeSystem $system, string $type, ?string $id, array $ask, string $address, int $from): array
    {
        $odd = $this->odd($ask, ['patient', '_count', 'page', '_format', ...($type === 'Observation' ? ['category'] : [])]);

        if ($odd !== null) {
            return $this->wrong($centre, $system, $type, $odd, $from);
        }

        $who = is_string($ask['patient'] ?? null) ? Str::after($ask['patient'], 'Patient/') : '';

        if ($id === null && $who === '') {
            return $this->wrong($centre, $system, $type, 'Say which patient: ?patient= and the number of the patient.', $from);
        }

        $open = ExchangeYes::query()->where('system_id', $system->id)->whereNull('ended_at');
        $file = $id === null ? null : $this->fileOf($type, $id);
        $yes = match (true) {
            $id !== null => $file === null ? null : $open->where('patient_id', $file)->first(),
            default => Str::isUuid($who) ? $open->find($who) : null,
        };
        $patient = $yes === null ? null : Patient::query()->find($yes->patient_id);
        $desk = app(ExchangeDesk::class);

        // The same words for a patient who does not exist, never said yes, or stopped.
        if ($yes === null || $patient === null || $desk->closed($yes, $system, $patient, $desk->today($centre)) !== null) {
            return $this->unknown($centre, $system, $type, $from);
        }

        $kinds = array_values(array_intersect($yes->kinds, $system->kinds, ExchangeRules::TYPES[$type]));

        if (is_string($ask['category'] ?? null)) {
            $kinds = array_values(array_intersect($kinds, ['vital-signs' => ['measured'], 'laboratory' => ['results']][Str::afterLast($ask['category'], '|')] ?? []));
        }

        $all = $kinds === [] ? [] : app(FhirBook::class)->of($type, $kinds, $yes, $patient, $centre, app(Looks::class)->of($centre)->name());

        if ($id !== null) {
            $one = array_values(array_filter($all, fn (array $r): bool => $r['id'] === $id))[0] ?? null;

            if ($one === null) {
                return $this->unknown($centre, $system, $type, $from);
            }

            $this->note($centre, $system, $type, null, $from, $yes->id, 1);

            return ['status' => 200, 'body' => $one];
        }

        [$count, $page] = [$this->many($ask), max(1, min(1000, (int) (is_string($ask['page'] ?? null) ? $ask['page'] : 1)))];
        $found = array_slice($all, ($page - 1) * $count, $count);
        $this->note($centre, $system, $type, null, $from, $yes->id, count($found));
        $next = count($all) > $page * $count ? $this->link("{$address}/{$type}", [...array_diff_key($ask, ['_format' => 0]), '_count' => $count, 'page' => $page + 1]) : null;

        return ['status' => 200, 'body' => $this->shapes->bundle($address, $found, count($all), $this->link("{$address}/{$type}", $ask), $next)];
    }

    /** The file that a number of a record belongs to. A file that was put together with another one counts as that one. */
    private function fileOf(string $type, string $id): ?string
    {
        $record = substr($id, 0, 36);

        if (! Str::isUuid($record)) {
            return null;
        }

        $file = match ($type) {
            'Observation' => VitalSigns::query()->whereKey($record)->value('patient_id') ?? LabWork::query()->whereKey(LabResult::query()->whereKey($record)->value('work_id'))->value('patient_id'),
            'DiagnosticReport' => LabWork::query()->whereKey($record)->value('patient_id'),
            'Condition' => Note::query()->whereKey($record)->value('patient_id'),
            default => Prescription::query()->whereKey($record)->value('patient_id'),
        };

        return $file === null ? null : (string) (Patient::query()->withoutGlobalScope('real')->whereKey($file)->value('merged_into') ?? $file);
    }

    /**
     * What this system may ask for, and wants.
     *
     * @return list<string>
     */
    private function types(ExchangeSystem $system, string $scope): array
    {
        $may = array_keys(array_filter(ExchangeRules::TYPES, fn (array $kinds): bool => $kinds === [] || array_intersect($kinds, $system->kinds) !== []));

        if (trim($scope) === '') {
            return $may;
        }

        preg_match_all('~(?<=^|\s)system/(\*|[A-Za-z]+)\.(?:read|rs|r|s)(?=\s|$)~', $scope, $wanted);

        return in_array('*', $wanted[1], true) ? $may : array_values(array_intersect($may, $wanted[1]));
    }

    /**
     * A part that we do not know is refused. Leaving it out quietly would give more than was asked for.
     *
     * @param  array<string, mixed>  $ask
     * @param  list<string>  $known
     */
    private function odd(array $ask, array $known): ?string
    {
        $odd = array_diff(array_map(strval(...), array_keys($ask)), $known);

        return $odd === [] ? null : 'We do not know this part of the question: '.mb_substr(implode(', ', $odd), 0, 80);
    }

    /** @param  array<string, mixed>  $ask */
    private function many(array $ask): int
    {
        $most = $this->rules->number('page');
        $count = is_string($ask['_count'] ?? null) ? (int) $ask['_count'] : $most;

        return $count < 1 ? $most : min($most, $count);
    }

    /** @param  array<string, mixed>  $ask */
    private function link(string $address, array $ask): string
    {
        return $ask === [] ? $address : "{$address}?".http_build_query($ask);
    }

    /** @return Reply */
    private function no(int $status, string $code, string $words): array
    {
        return ['status' => $status, 'body' => $this->shapes->problem($code, $words)];
    }

    /** @return Reply */
    private function wrong(Centre $centre, ExchangeSystem $system, string $type, string $words, int $from): array
    {
        $this->note($centre, $system, $type, 'odd question', $from);

        return $this->no(400, 'not-supported', $words);
    }

    /** @return Reply */
    private function unknown(Centre $centre, ExchangeSystem $system, string $type, int $from): array
    {
        $this->note($centre, $system, $type, 'no yes', $from);

        return $this->no(404, 'not-found', 'Nothing here for this number.');
    }

    private function note(Centre $centre, ExchangeSystem $system, string $what, ?string $why, ?int $from = null, ?string $yes = null, int $many = 0, bool $counts = true): void
    {
        $ms = $from === null ? 0 : intdiv(hrtime(true) - $from, 1_000_000);
        ExchangeCall::create(['system_id' => $system->id, 'yes_id' => $yes, 'what' => $what, 'result' => $why === null ? 'read' : 'refused', 'why' => $why, 'many' => $many, 'ms' => $ms]);

        if (! $counts) {
            return;
        }

        // One line for HQ with numbers of today only.
        $numbers = [$why === null ? 1 : 0, $why === null ? 0 : 1, $ms >= $this->rules->number('slowMs') ? 1 : 0];
        DB::statement('insert into exchange_states as s (for_centre_id, day, answered, refused, slow, worked_at) values (?, ?, ?, ?, ?, ?) on conflict (for_centre_id) do update set
            answered = excluded.answered + case when s.day = excluded.day then s.answered else 0 end, refused = excluded.refused + case when s.day = excluded.day then s.refused else 0 end,
            slow = excluded.slow + case when s.day = excluded.day then s.slow else 0 end, day = excluded.day, worked_at = coalesce(excluded.worked_at, s.worked_at)',
            [$centre->id, app(ExchangeDesk::class)->today($centre), ...$numbers, $why === null ? now() : null]);
    }

    private function centre(string $id): ?Centre
    {
        return ! Str::isUuid($id) ? null : Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->find($id);
    }

    private function slot(string $short): string
    {
        return 'exchange:'.hash('sha256', $short);
    }
}
