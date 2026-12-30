<?php

declare(strict_types=1);

namespace App\AfterHome;

use App\Centres\StaffMember;
use App\Country\Country;
use App\Wards\Stay;
use Illuminate\Support\Carbon;

/** How a report looks: the same for the hospital, the patient and the next doctor. */
final readonly class NextPages
{
    public function __construct(private AfterRules $rules, private NextDesk $desk) {}

    /** @return array<string, mixed> */
    public function report(NextReport $r, Country $country): array
    {
        return [
            'id' => $r->id, 'parts' => array_values(array_filter(array_map(fn (string $k): ?array => ($r->body['parts'][$k] ?? '') === '' ? null : ['key' => $k, 'title' => $this->rules->parts[$k], 'words' => $r->body['parts'][$k]], array_keys($this->rules->parts)))),
            'asks' => $r->body['asks'], 'contact' => $r->body['contact'], 'medicines' => $r->medicines, 'by' => $this->name($r->made_by), 'at' => self::time($r->created_at, $country),
            'signed' => $r->signed_at === null ? null : ['by' => $this->name((string) $r->signed_by), 'at' => self::time($r->signed_at, $country)], 'private' => $this->desk->veryPrivate($r),
        ];
    }

    /** @return list<array<string, mixed>> The doctors of one report, the newest first */
    public function doors(NextReport $r, Country $country, bool $inside): array
    {
        $late = AfterRule::now()?->body['readDays'];

        return array_values(NextDoor::query()->where('report_id', $r->id)->orderByDesc('created_at')->orderBy('id')->get()->map(function (NextDoor $d) use ($country, $inside, $late): array {
            $took = NextLook::query()->where(['door_id' => $d->id, 'what' => 'took'])->first();

            return [
                'id' => $d->id, 'who' => $d->who, 'state' => $d->state === 'open' && $d->until?->isPast() ? 'over' : $d->state, 'why' => $d->stopped_why, 'answer' => $d->answer === null || $d->answered_at === null ? null : [...$d->answer, 'at' => self::time($d->answered_at, $country)],
                'opened' => $d->opened_at === null ? null : self::time($d->opened_at, $country), 'until' => $d->until === null ? null : self::time($d->until, $country), 'read' => $d->read_at === null ? null : self::time($d->read_at, $country),
                'late' => $d->state === 'open' && $d->read_at === null && $late !== null && $d->opened_at !== null && $d->opened_at->copy()->addDays($late)->isPast(),
                'took' => $took === null ? null : ['by' => $took->by, 'at' => self::time($took->created_at, $country)], 'talk' => $inside ? $this->talk($d, $country) : [],
            ];
        })->all());
    }

    /** @return list<array{id: int, words: string, at: string, reply: ?array{words: string, by: string, at: string}}> */
    public function talk(NextDoor $door, Country $country): array
    {
        $lines = NextLook::query()->where('door_id', $door->id)->whereIn('what', ['asked', 'answered'])->orderBy('id')->get();
        $replies = $lines->where('what', 'answered')->keyBy(fn (NextLook $l): int => (int) ($l->words['of'] ?? 0));

        return array_values($lines->where('what', 'asked')->map(fn (NextLook $l): array => ['id' => $l->id, 'words' => (string) ($l->words['words'] ?? ''), 'at' => self::time($l->created_at, $country), 'reply' => ($r = $replies->get($l->id)) === null ? null : ['words' => (string) ($r->words['words'] ?? ''), 'by' => $r->by, 'at' => self::time($r->created_at, $country)]])->all());
    }

    public static function signed(Stay $stay): ?NextReport
    {
        return NextReport::query()->where('stay_id', $stay->id)->whereNotNull('signed_at')->whereNull('off_at')->first();
    }

    public static function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }

    private function name(string $id): string
    {
        return (string) StaffMember::query()->find($id)?->name;
    }
}
