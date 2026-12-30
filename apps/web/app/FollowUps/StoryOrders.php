<?php

declare(strict_types=1);

namespace App\FollowUps;

use App\Access\Ability;
use App\Care\CareBook;
use App\Care\StoryLines;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Imaging\ImageBook;
use App\Imaging\ImageOrder;
use App\Imaging\ImageReading;
use App\Imaging\ImageReport;
use App\Imaging\PictureReport;
use App\Inbox\OrderSets;
use App\Lab\LabBook;
use App\Lab\LabOrder;
use App\Lab\LabReport;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\LocalLab\SameTests;
use App\Patients\Patient;
use App\Specialists\SpecialistBook;
use App\Updates\Updates;

/**
 * Tests, pictures and results on the story of a patient, and what can be ordered from the note.
 *
 * @phpstan-import-type Entry from StoryLines
 */
final readonly class StoryOrders
{
    /** Instead of the name of a test such as HIV, on pages that lie open on a desk. */
    public const string CAREFUL = 'A test with rules of its own';

    public function __construct(private FollowDesk $desk, private FollowReport $follow, private FollowRules $rules, private LabReport $lab, private ImageReport $images, private ImageReading $reading, private StoryLines $lines, private Updates $updates, private SpecialistBook $people, private OrderSets $sets) {}

    /** @return array{orders: ?array<string, mixed>} */
    public function onStory(Patient $patient, Centre $centre, StaffMember $me): array
    {
        if (! $this->desk->on($centre) || ! $me->may(Ability::FollowUp)) {
            return ['orders' => null];
        }

        $tests = $me->may(Ability::OrderTests) && $this->updates->has(LabBook::UPDATE, $centre);
        $pictures = $me->may(Ability::OrderImages) && $this->updates->has(ImageBook::UPDATE, $centre) && $this->images->isUsed();
        $list = $tests ? $this->lab->list(false) : ['labs' => [], 'tests' => []];

        return ['orders' => [
            'tests' => $tests ? ['labs' => $list['labs'], 'tests' => $list['tests'], 'often' => $this->often($me), 'alike' => app(SameTests::class)->names($centre), 'quick' => $this->sets->offer($patient, $centre, $me)] : null,
            'exams' => $pictures ? $this->images->exams(true) : null,
            'inApp' => $this->people->sees($patient),
            'waiting' => $this->waiting($patient, Country::of($centre->country), $tests, $pictures),
            'follow' => $this->follow->of($patient, Country::of($centre->country), $me), 'people' => $this->follow->people(), 'me' => $me->id,
        ]];
    }

    /**
     * @param  list<string>  $files
     * @return list<Entry>
     */
    public function entries(array $files, Centre $centre, string $name, int $most, StaffMember $me): array
    {
        if (! $this->desk->on($centre)) {
            return [];
        }

        return [
            ...($me->may(Ability::OrderTests) && $this->updates->has(LabBook::UPDATE, $centre) ? $this->results($files, $centre, $name, $most) : []),
            ...($me->may(Ability::OrderImages) && $this->updates->has(ImageBook::UPDATE, $centre) ? $this->pictures($files, $centre, $name, $most) : []),
        ];
    }

    /**
     * @param  list<string>  $files
     * @return list<Entry>
     */
    private function results(array $files, Centre $centre, string $name, int $most): array
    {
        $names = StaffMember::query()->pluck('name', 'id');
        $works = LabWork::query()->whereIn('patient_id', $files)->whereNotNull('released_id')->orderByDesc('released_at')->limit($most)->get();
        $results = LabResult::query()->whereKey($works->pluck('released_id')->all())->get()->keyBy('id');

        return array_values($works->map(function (LabWork $w) use ($centre, $name, $names, $results): array {
            $again = $w->doubt || $w->state !== 'out';
            // The name of an HIV test does not stand on a page that is open on a desk. Who needs it opens the result, and that is written down.
            $text = $w->careful ? 'Open it to read it' : ($again ? 'The laboratory looks at it again. Do not decide on it' : $this->inWords($results->get($w->released_id)->values ?? []));

            return [
                ...$this->lines->entry($w->id, 'test', $this->lines->here($w->released_at ?? $w->came_at, $centre), $w->careful ? self::CAREFUL : $w->test, text: $text, by: (string) $names->get($w->ordered_by), centre: $name),
                'result' => ['version' => $w->version, 'flag' => $w->careful ? '' : $w->flag, 'call' => $w->call === 'open', 'seen' => $w->seen_at !== null, 'told' => $w->shown_id !== null || $w->told_at !== null, 'again' => $again],
            ];
        })->all());
    }

    /**
     * @param  list<string>  $files
     * @return list<Entry>
     */
    private function pictures(array $files, Centre $centre, string $name, int $most): array
    {
        $names = StaffMember::query()->pluck('name', 'id');

        $orders = ImageOrder::query()->whereIn('patient_id', $files)->where('state', 'done')->orderByDesc('done_at')->limit($most)->get();
        $reports = PictureReport::query()->whereKey($orders->pluck('report_id')->filter()->all())->get()->keyBy('id');

        return array_values($orders->map(function (ImageOrder $o) use ($reports, $names, $centre, $name): array {
            $report = $reports->get((string) $o->report_id);
            $again = $report !== null && $this->reading->isHeld($o);

            return [
                ...$this->lines->entry($o->id, 'picture', $this->lines->here($o->done_at ?? $o->created_at, $centre), $o->about['exam'].($o->side === '' ? '' : ", {$o->side}"), text: $report === null ? $o->about['reason'] : ($again ? 'The radiologist looks at it again. Do not decide on it' : $report->body['conclusion']), by: (string) $names->get($o->ordered_by), centre: $name),
                ...($report === null ? [] : ['report' => ['call' => $o->call === 'open', 'seen' => $o->report_seen_at !== null, 'again' => $again, 'by' => (string) $names->get($report->signed_by)]]),
            ];
        })->all());
    }

    /** @return list<array{id: string, kind: string, what: string, state: string, at: string, urgent: bool}> Ordered, and no result yet */
    private function waiting(Patient $patient, Country $country, bool $tests, bool $pictures): array
    {
        $files = CareBook::files($patient);
        $rows = [];

        if ($tests) {
            $samples = LabSample::query()->with(['order', 'lab'])->whereIn('patient_id', $files)->where('state', '<>', 'off')->where('settled', false)->where('created_at', '>', now()->subDays(90))->oldest()->limit(60)->get();
            $done = LabWork::query()->whereIn('sample_id', $samples->modelKeys())->get(['id', 'centre_id', 'sample_id', 'released_id', 'state'])->groupBy('sample_id')->filter(fn ($same): bool => $same->every(fn (LabWork $w): bool => $w->released_id !== null || in_array($w->state, ['off', 'pilot'], true)));

            $careful = LabTest::query()->where('careful', true)->pluck('id')->all();

            foreach ($samples as $s) {
                // At another laboratory its way ends for us.
                $done->has($s->id) || ($s->state === 'here' && ! $s->lab->own) || $rows[] = ['id' => $s->id, 'kind' => 'test', 'what' => array_intersect($s->test_ids ?? [], $careful) === [] ? implode(', ', $s->tests) : self::CAREFUL, 'state' => $s->state, 'at' => $s->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'urgent' => $s->order->urgent];
            }
        }

        if ($pictures) {
            foreach (ImageOrder::query()->whereIn('patient_id', $files)->whereNotIn('state', ['done', 'off'])->oldest()->limit(30)->get() as $o) {
                $rows[] = ['id' => $o->id, 'kind' => 'picture', 'what' => $o->about['exam'].($o->side === '' ? '' : ", {$o->side}"), 'state' => $o->state, 'at' => $o->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'urgent' => $o->urgent];
            }
        }

        return $rows;
    }

    /** @return list<string> What this person orders most often */
    private function often(StaffMember $me): array
    {
        $orders = LabOrder::query()->where('ordered_by', $me->id)->where('created_at', '>', now()->subDays($this->rules->oftenDays))->latest()->limit(200)->pluck('id');
        $ids = LabSample::query()->whereIn('order_id', $orders->all())->get(['id', 'centre_id', 'test_ids'])->flatMap(fn (LabSample $s): array => $s->test_ids ?? []);

        return array_values($ids->countBy()->sortDesc()->keys()->map(strval(...))->take($this->rules->often)->all());
    }

    /** @param  list<array{key: string, name: string, unit: string, kind: string, value: string, low: string, high: string, flag: string}>  $values */
    private function inWords(array $values): string
    {
        $flags = ['low' => ' (below)', 'high' => ' (above)', 'odd' => ' (not as usual)', 'call' => ' (cannot wait)'];

        return implode('; ', array_map(fn (array $v): string => trim("{$v['name']} {$v['value']} {$v['unit']}").($flags[$v['flag']] ?? ''), $values));
    }
}
