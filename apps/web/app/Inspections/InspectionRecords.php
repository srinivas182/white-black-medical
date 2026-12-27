<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Checks\PolicyReport;
use App\Checks\Risk;
use App\Country\Country;
use App\LabQuality\LabFix;
use App\LabQuality\LabMethod;
use App\LabQuality\LabMethodVersion;
use App\Machines\CentreMachine;
use App\Patients\Patient;
use App\Quality\CheckList;
use App\Quality\CheckRound;
use App\Quality\Infection;
use App\Quality\InfectionKind;
use App\Quality\QualityTask;
use App\Safety\Incident;
use App\Safety\IncidentStep;
use App\Safety\PaperDesk;
use App\Safety\SafetyRules;
use App\Safety\WorkPaper;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfMove;
use App\Shelf\ShelfRules;
use App\Staff\Learned;
use Illuminate\Support\Carbon;

/**
 * The lists that an inspector can see, each as a plain table of what the centre has written down.
 * No name of a patient stands in any of them, and what is left out is said on top.
 *
 * @phpstan-type Sheet array{title: string, about: string, columns: list<string>, rows: list<list<string>>, more: bool}
 */
final readonly class InspectionRecords
{
    public function __construct(private InspectionRules $rules, private SafetyRules $safety, private PaperDesk $papers, private ShelfRules $shelf) {}

    /** @return Sheet */
    public function sheet(string $subject, Inspection $i, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $from = Carbon::parse($i->records_from, $country->timezone)->utc();
        $to = Carbon::parse($i->records_until, $country->timezone)->addDay()->utc();
        $names = StaffMember::query()->pluck('name', 'id');
        $most = $this->rules->number('rowsMost') + 1;
        $day = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->toDateString();
        $name = fn (?string $id): string => $id === null ? '' : (string) $names->get($id);

        [$columns, $rows] = match ($subject) {
            'licences' => [['Whose', 'Paper', 'Number', 'Good until'], WorkPaper::query()->where('gone', false)->orderBy('ends_on')->orderBy('id')->limit($most)->get()->map(fn (WorkPaper $p): array => [$p->staff_member_id === null ? 'The centre' : $name($p->staff_member_id), $this->papers->title($p), $p->number, $p->ends_on])->all()],
            'medicines' => [['Day', 'Medicine', 'What', 'Amount', 'Balance', 'File number', 'By', 'Second person'], $this->moves($from, $to, $most, $country)],
            'machines' => [['Machine', 'Serial number', 'Place', 'State', 'Last service', 'Every', 'Last check', 'Radiation'], CentreMachine::query()->where('stage', '<>', 'gone')->orderBy('name')->orderBy('id')->limit($most)->get()->map(fn (CentreMachine $m): array => [$m->name, $m->serial, $m->place, ['use' => 'In use', 'out' => 'Not in use', 'away' => 'Away for repair'][$m->stage] ?? $m->stage, (string) $m->service_on, $m->service_months > 0 ? "{$m->service_months} months" : '', (string) $m->check_on, $m->radiation ? 'Yes' : 'No'])->all()],
            'incidents' => [['Number', 'Day', 'What kind', 'Level, 1 is the worst', 'State', 'Steps done'], $this->incidents($i, $most)],
            'infections' => [['Kind', 'Began', 'Certain', 'Reported', 'Number of the report', 'Over'], $this->infections($i, $most, $day)],
            'rounds' => [['Day', 'List', 'Place', 'Good', 'By'], $this->rounds($from, $to, $most, $day, $name)],
            'repairs' => [['Day', 'What', 'Until', 'Done', 'Looked at by'], QualityTask::query()->where(fn ($q) => $q->whereNotNull('round_id')->orWhereNotNull('risk_id'))->where('created_at', '>=', $from)->where('created_at', '<', $to)->orderByDesc('created_at')->orderByDesc('id')->limit($most)->get()->map(fn (QualityTask $t): array => [$day($t->created_at), $t->title, $t->due_on, $t->done_at === null ? 'Not yet' : $day($t->done_at), $name($t->looked_by)])->all()],
            'policies' => [['Policy', 'Version', 'Counts until', 'Read by'], array_map(fn (array $r): array => [$r['name'], $r['number'] === null ? 'Not approved' : (string) $r['number'], (string) $r['until'], $r['number'] === null ? '' : count(array_intersect($r['must'], $r['has'])).' of '.count($r['must'])], app(PolicyReport::class)->rows($centre))],
            'risks' => [['Number', 'What can go wrong', 'How high, 1 to 9', 'First', 'State', 'Look again'], Risk::query()->orderBy('number')->limit($most)->get()->map(fn (Risk $r): array => [(string) $r->number, $r->title, (string) ($r->likely * $r->bad), (string) $r->first, $r->state === 'open' ? 'Watched' : 'Over', $r->state === 'open' ? $r->look_on : ''])->all()],
            'lab' => [['What', 'Name', 'State', 'Day'], $this->lab($from, $to, $most, $day)],
            default => [['Who', 'Training', 'Day', 'Counts until'], Learned::query()->with('training')->where('gone', false)->orderByDesc('day')->orderBy('id')->limit($most)->get()->map(fn (Learned $l): array => [$name($l->staff_member_id), $l->training->title, $l->day, (string) $l->ends_on])->all()],
        };
        $rows = array_values($rows);

        return [...$this->rules->subjects[$subject], 'columns' => $columns, 'rows' => array_slice($rows, 0, $most - 1), 'more' => count($rows) >= $most];
    }

    /** @return list<list<string>> */
    private function moves(Carbon $from, Carbon $to, int $most, Country $country): array
    {
        $files = Patient::query()->withoutGlobalScope('real')->pluck('file_number', 'id');
        $moves = ShelfMove::query()->with(['person', 'second.person'])->whereIn('item_id', ShelfItem::query()->where('book', true)->select('id'))->whereNotIn('kind', ShelfMove::INSIDE)->where('created_at', '>=', $from)->where('created_at', '<', $to)->orderBy('id')->limit($most)->get();
        $items = ShelfItem::query()->whereKey($moves->pluck('item_id')->unique()->all())->get()->keyBy('id');

        return array_values($moves->map(fn (ShelfMove $m): array => [$m->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), (string) $items->get($m->item_id)?->title(), $this->shelf->kind($m->kind), (string) $m->amount, (string) $m->balance, $m->patient_id === null ? '' : (string) $files->get($m->patient_id), $m->person->name, $m->second->person->name ?? ''])->all());
    }

    /** @return list<list<string>> */
    private function incidents(Inspection $i, int $most): array
    {
        $rows = Incident::query()->whereBetween('day', [$i->records_from, $i->records_until])->orderBy('number')->limit($most)->get();
        $steps = IncidentStep::query()->whereIn('incident_id', $rows->modelKeys())->get()->groupBy('incident_id');

        return array_values($rows->map(fn (Incident $x): array => [(string) $x->number, $x->day, $this->safety->kindTitle($x->kind), (string) $x->level, ['open' => 'New', 'working' => 'Being worked on', 'closed' => 'Closed'][$x->stage] ?? $x->stage, ($all = $steps->get($x->id, collect()))->whereNotNull('done_at')->count().' of '.$all->count()])->all());
    }

    /**
     * @param  callable(Carbon): string  $day
     * @return list<list<string>>
     */
    private function infections(Inspection $i, int $most, callable $day): array
    {
        $kinds = InfectionKind::query()->pluck('name', 'id');

        return array_values(Infection::query()->where('wrong', false)->whereBetween('began_on', [$i->records_from, $i->records_until])->orderBy('began_on')->orderBy('id')->limit($most)->get()
            ->map(fn (Infection $x): array => [(string) $kinds->get($x->kind_id), $x->began_on, $x->sure ? 'Yes' : 'Not yet', $x->report === 0 ? 'Not needed' : ($x->reported_at === null ? 'No' : $day($x->reported_at)), (string) $x->report_number, (string) $x->over_on])->all());
    }

    /**
     * @param  callable(Carbon): string  $day
     * @param  callable(?string): string  $name
     * @return list<list<string>>
     */
    private function rounds(Carbon $from, Carbon $to, int $most, callable $day, callable $name): array
    {
        $lists = CheckList::query()->pluck('name', 'id');

        return array_values(CheckRound::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->orderByDesc('created_at')->orderByDesc('id')->limit($most)->get()->map(fn (CheckRound $r): array => [$day($r->created_at), (string) $lists->get($r->list_id), $r->place, "{$r->good} of {$r->seen}", $name($r->done_by)])->all());
    }

    /**
     * @param  callable(Carbon): string  $day
     * @return list<list<string>>
     */
    private function lab(Carbon $from, Carbon $to, int $most, callable $day): array
    {
        $versions = LabMethodVersion::query()->where('state', 'current')->get(['id', 'centre_id', 'method_id', 'number', 'valid_until'])->keyBy('method_id');
        $methods = LabMethod::query()->where('active', true)->orderBy('name')->get()->map(fn (LabMethod $m): array => ['Method', $m->name, $versions->has($m->id) ? "Version {$versions[$m->id]->number}" : 'Not approved', (string) ($versions[$m->id]->valid_until ?? '')]);
        $fixes = LabFix::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->orderBy('number')->limit($most)->get()->map(fn (LabFix $f): array => ['Repair', "{$f->number}. {$f->title}", ['open' => 'New', 'doing' => 'Being repaired', 'proof' => 'Being checked', 'closed' => 'Closed'][$f->step] ?? $f->step, $day($f->created_at)]);

        return [...array_values($methods->all()), ...array_values($fixes->all())];
    }
}
