<?php

declare(strict_types=1);

namespace App\NoteHelp;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The help with notes, in the shape that screens need. */
final readonly class HelpReport
{
    private const int WEEKS = 8;

    /** Fewer notes say nothing about "8 of 10". */
    private const int ENOUGH = 10;

    public function __construct(private HelpRules $rules, private NoteHelper $helper, private SecondSignature $second, private Updates $updates) {}

    /** @return array{help: ?array<string, mixed>, templates: list<array<string, mixed>>, second: ?array{doctors: list<array{id: string, name: string}>}} */
    public function onStory(Patient $patient, Centre $centre, StaffMember $me): array
    {
        $on = $this->helper->on($centre);
        $service = $on ? $this->helper->service() : null;
        $open = $this->helper->open($patient, $me);

        return [
            // Without a service nothing is offered. A draft that is there already can still be used.
            'help' => $service === null && $open === null ? null : ['ready' => $service !== null, 'practice' => $service === 'test', 'mine' => $open === null ? null : $this->view($open)],
            'templates' => $this->updates->has(SecondSignature::UPDATE, $centre) ? $this->templates($me) : [],
            'second' => $this->second->needs($me, $centre) ? ['doctors' => $this->second->doctors()] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function view(NoteHelp $help): array
    {
        return ['id' => $help->id, 'state' => $help->state, 'way' => $help->way, 'problem' => $help->problem, 'practice' => $help->service === 'test', 'draft' => $help->state === 'ready' ? $help->draft : null];
    }

    /**
     * How good the drafts are. Numbers only: no patient, no words. The owner sees all, everybody else the own ones.
     *
     * @return array<string, mixed>
     */
    public function numbers(StaffMember $me, bool $all, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $monday = $country->today()->startOfWeek();
        $rows = NoteHelp::query()->whereNull('image_id')->when(! $all, fn ($q) => $q->where('asked_by', $me->id))->where('created_at', '>=', $monday->copy()->subWeeks(self::WEEKS - 1)->utc())->get(['id', 'centre_id', 'state', 'way', 'took', 'lines', 'flagged', 'used_lines', 'changed', 'created_at'])->toBase();
        $signed = $rows->where('state', 'used')->whereNotNull('changed');
        $light = $signed->filter(fn (NoteHelp $h): bool => $h->changed <= $this->rules->rules['lightPercent'])->count();
        $done = $rows->whereIn('state', ['used', 'thrown', 'ready']);

        return [
            'all' => $all, 'ready' => $this->helper->service() !== null, 'practice' => $this->helper->service() === 'test', 'on' => $this->helper->on($centre),
            'numbers' => [
                'signed' => $signed->count(), 'light' => $signed->isEmpty() ? null : round(10 * $light / $signed->count(), 1), 'enough' => $signed->count() >= self::ENOUGH, 'goal' => $this->rules->rules['goalOfTen'],
                'changed' => $signed->isEmpty() ? null : (int) round((float) $signed->median('changed')), 'took' => ($took = $rows->whereNotNull('took'))->isEmpty() ? null : (int) round((float) $took->median('took')),
                'flagged' => $done->sum('lines') === 0 ? null : (int) round(100 * $done->sum('flagged') / $done->sum('lines')),
            ],
            'weeks' => $this->weeks($signed, $monday),
            'ends' => array_values(array_filter([
                ['name' => 'Signed', 'value' => $rows->where('state', 'used')->count()], ['name' => 'Thrown away', 'value' => $rows->where('state', 'thrown')->count()], ['name' => 'Did not work', 'value' => $rows->where('state', 'failed')->count()],
            ], fn (array $r): bool => $r['value'] > 0)),
            'ways' => array_values(array_filter(array_map(fn (string $way, array $w): array => ['name' => $w['title'], 'value' => $rows->where('way', $way)->count()], array_keys($this->rules->rules['ways']), $this->rules->rules['ways']), fn (array $r): bool => $r['value'] > 0)),
        ];
    }

    /** @return list<array<string, mixed>> The own kind of work first */
    private function templates(StaffMember $me): array
    {
        return array_values(collect($this->rules->templates)->filter(fn (array $t): bool => array_intersect($t['for'], $me->roles) !== [])->map(fn (array $t, string $key): array => ['key' => $key, 'title' => $t['title'], 'prompts' => (object) $t['prompts']])->all());
    }

    /**
     * @param  Collection<int, NoteHelp>  $signed
     * @return array{labels: list<string>, light: list<int>, more: list<int>}
     */
    private function weeks(Collection $signed, Carbon $monday): array
    {
        $out = ['labels' => [], 'light' => [], 'more' => []];

        for ($i = self::WEEKS - 1; $i >= 0; $i--) {
            $from = $monday->copy()->subWeeks($i);
            $of = $signed->filter(fn (NoteHelp $h): bool => $h->created_at->gte($from) && $h->created_at->lt($from->copy()->addWeek()));
            $light = $of->filter(fn (NoteHelp $h): bool => $h->changed <= $this->rules->rules['lightPercent'])->count();
            [$out['labels'][], $out['light'][], $out['more'][]] = [$from->format('j M'), $light, $of->count() - $light];
        }

        return $out;
    }
}
