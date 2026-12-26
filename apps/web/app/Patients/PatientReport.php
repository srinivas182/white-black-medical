<?php

declare(strict_types=1);

namespace App\Patients;

use App\Activity\Activity;
use App\Booking\CareLink;
use Illuminate\Support\Carbon;

/** Patients in the shape that screens need, and the numbers above them. */
final class PatientReport
{
    private const string ZONE = 'Africa/Johannesburg';

    /** @return array{id: string, number: int, name: string, birthDate: string, age: int, payer: string, phone: ?string, unchecked: bool} */
    public function line(Patient $p): array
    {
        return ['id' => $p->id, 'number' => $p->file_number, 'name' => $p->name(), 'birthDate' => $p->birth_date, 'age' => Carbon::parse($p->birth_date)->age, 'payer' => $p->payer, 'phone' => $p->phone, 'unchecked' => $p->unchecked];
    }

    /** @return array<string, mixed> */
    public function full(Patient $p): array
    {
        return [
            ...$this->line($p),
            'firstName' => $p->first_name, 'lastName' => $p->last_name, 'sex' => $p->sex, 'idKind' => $p->id_kind, 'idNumber' => $p->id_number, 'medicalAid' => $p->medical_aid, 'messages' => $p->messages, 'oldNumber' => $p->old_number,
            'app' => CareLink::query()->where(['patient_id' => $p->id, 'sees_all' => true])->exists(),
            'since' => $p->created_at->setTimezone(self::ZONE)->format('j M Y'),
            'looks' => Activity::query()->where('patient_id', $p->id)->orderByDesc('id')->limit(20)->get()->map(fn (Activity $a): array => [
                'id' => $a->id, 'actor' => $a->actor, 'action' => $a->action, 'details' => $a->details, 'at' => $a->created_at->setTimezone(self::ZONE)->format('j M, H:i'),
            ])->all(),
        ];
    }

    /** @return array{all: int, week: int, medicalAid: int, noId: int, seconds: ?int, days: array{labels: list<string>, values: list<int>}} */
    public function numbers(): array
    {
        $first = Carbon::now(self::ZONE)->startOfDay()->subDays(6);
        $n = Patient::query()->toBase()->selectRaw("count(*) as total, count(*) filter (where created_at >= ?) as fresh, count(*) filter (where payer = 'medical_aid') as aid, count(*) filter (where id_kind = 'none') as no_id, percentile_cont(0.5) within group (order by seconds) as seconds", [$first])->first();
        $found = Patient::query()->toBase()->where('created_at', '>=', $first)->selectRaw('(created_at at time zone ?)::date as day, count(*) as n', [self::ZONE])->groupBy('day')->pluck('n', 'day');
        $labels = $values = [];

        for ($i = 0; $i < 7; $i++) {
            $day = $first->copy()->addDays($i);
            $labels[] = $day->format('D');
            $values[] = (int) ($found[$day->toDateString()] ?? 0);
        }

        return ['all' => (int) ($n->total ?? 0), 'week' => (int) ($n->fresh ?? 0), 'medicalAid' => (int) ($n->aid ?? 0), 'noId' => (int) ($n->no_id ?? 0), 'seconds' => isset($n->seconds) ? (int) round((float) $n->seconds) : null, 'days' => ['labels' => $labels, 'values' => $values]];
    }
}
