<?php

declare(strict_types=1);

namespace App\Theatre;

use App\Access\Ability;
use App\BeforeOperation\BeforeDesk;
use App\BeforeOperation\BeforePages;
use App\BeforeOperation\BeforeRules;
use App\BeforeOperation\Operation;
use App\BeforeOperation\OperationSheet;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\Monitors\MonitorDesk;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfStock;
use App\Sleep\SleepDesk;
use App\Specialists\SpecialistBook;
use App\TheatreCount\CountDesk;
use App\TheatreCount\CountPages;
use App\TheatrePlan\PlanDesk;
use App\TheatreStock\TheatreStockDesk;
use App\TheatreStock\TheatreUse;
use App\Wards\AllergyWords;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What the team of an operation sees: the list, one case, and the words of the hospital. */
final readonly class TheatrePages
{
    public function __construct(private TheatreRules $rules, private TheatreDesk $desk, private BeforeRules $languages, private SpecialistBook $people, private WardGate $gate) {}

    /** For the menu: notes of mine that nobody has signed yet, after the operation. */
    public function waiting(StaffMember $me): int
    {
        return TheatreCase::query()->where('surgeon_id', $me->id)->whereNull('closed_at')->whereNull('off_at')->whereIn('id', TheatreLine::query()->where('moment', 'leave')->select('case_id'))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $cases = TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>=', $today->copy()->utc()))->orderBy('day')->orderByRaw('at is null')->orderBy('at')->orderBy('id')->limit($this->rules->number('mostOpen'))->get();
        $wards = $this->wards($cases->pluck('patient_id')->filter()->all());
        $names = StaffMember::query()->pluck('name', 'id');
        $lines = TheatreLine::query()->whereIn('case_id', $cases->modelKeys())->orderBy('id')->get()->toBase()->groupBy('case_id');
        $counts = app(CountDesk::class)->on($centre) ? app(CountPages::class)->states(array_values($cases->pluck('id')->all())) : null;
        $rows = $cases->toBase()->filter(fn (TheatreCase $c): bool => $this->gate->shows($centre, $me, $wards[$c->patient_id ?? ''] ?? null))
            ->map(fn (TheatreCase $c): array => ['id' => $c->id, 'name' => $c->name(), 'number' => $c->file()?->file_number, 'what' => $c->what, 'side' => $c->side, 'day' => $c->day, 'at' => $this->time($c->at, $country), 'urgent' => $c->urgent !== null, 'surgeon' => (string) $names->get($c->surgeon_id), 'mine' => $c->surgeon_id === $me->id, 'count' => $counts[$c->id] ?? null, ...$this->state($c, $lines->get($c->id) ?? new Collection)]);

        return ['today' => $today->toDateString(), 'rows' => array_values($rows->all()), 'chart' => $this->chart($country), 'things' => app(TheatreStockDesk::class)->on($centre) && $me->may(Ability::FindImplants), 'monitors' => app(MonitorDesk::class)->on($centre), 'plan' => app(PlanDesk::class)->on($centre), 'sleep' => app(SleepDesk::class)->on($centre), 'samples' => $counts === null ? null : app(CountPages::class)->waits(), 'hasCheck' => app(TheatreFormDesk::class)->counts('check') !== null, 'can' => ['add' => $me->may(Ability::KeepTheatre), 'write' => $me->may(Ability::WriteTheatreForms)], 'who' => $me->may(Ability::KeepTheatre) ? $this->free($centre, $me, $country) : [], 'surgeons' => $this->surgeons(), 'me' => $me->id];
    }

    /** @return array<string, mixed> */
    public function case(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $c = TheatreCase::query()->with(['patient', 'arrival'])->findOrFail($id);
        $file = $c->file();
        abort_unless($this->gate->shows($centre, $me, $file === null ? null : ($this->wards([$file->id])[$file->id] ?? null)), 404);
        $file === null || $this->people->read('theatre', $file, $me);
        $lines = $this->desk->lines($c);
        $forms = TheatreForm::query()->whereNotNull('signed_at')->whereNull('off_at')->orderBy('lang')->get();
        $yes = $lines->whereIn('kind', ['yes', 'without'])->last();
        $mark = $lines->whereIn('kind', ['mark', 'unmark'])->last();
        $note = $lines->whereIn('kind', ['note', 'signed'])->last();
        $check = $forms->first(fn (TheatreForm $f): bool => $f->kind === 'check');
        $said = $this->desk->said($c, $lines);

        return [
            'id' => $c->id, 'version' => $c->version, 'patient' => $file === null ? null : $this->people->who($file), 'name' => $c->name(), 'arrival' => $c->arrival?->number, 'allergies' => $file === null ? [] : AllergyWords::ofFile($file->id, $country), 'child' => $file !== null && Carbon::parse($file->birth_date)->diffInYears($country->today()) < $this->rules->number('adult'),
            'what' => $c->what, 'side' => $c->side, 'day' => $c->day, 'at' => $this->time($c->at, $country), 'urgent' => $c->urgent, 'surgeon' => ['id' => $c->surgeon_id, 'name' => (string) StaffMember::query()->find($c->surgeon_id)?->name], 'open' => $c->closed_at === null && $c->off_at === null, 'off' => $c->off_words, ...$this->state($c, $lines), 'home' => $this->home($c, $lines),
            'yes' => $yes === null ? null : [...$yes->body, 'kind' => $yes->kind, 'at' => $this->time($yes->created_at, $country), 'langTitle' => isset($yes->body['lang']) ? ($this->languages->languages[$yes->body['lang']] ?? $yes->body['lang']) : null, 'words' => isset($yes->body['form']) ? TheatreForm::query()->whereKey((string) $yes->body['form'])->firstOrFail()->body['words'] : null],
            'back' => $said !== 'back' || ($b = $lines->where('kind', 'back')->last()) === null || ($yes !== null && $yes->id > $b->id) ? null : [...$b->body, 'at' => $this->time($b->created_at, $country)],
            'mark' => $mark === null ? null : [...$mark->body, 'kind' => $mark->kind, 'at' => $this->time($mark->created_at, $country)],
            'moments' => array_map(function (string $m) use ($lines, $c, $check, $country): array {
                $last = $lines->where('moment', $m)->last();

                return ['key' => $m, 'state' => $this->desk->moment($c, $lines, $m), 'lines' => $check?->lines($m) ?? [], 'last' => $last === null ? null : [...$last->body, 'kind' => $last->kind, 'at' => $this->time($last->happened_at, $country), 'written' => $last->late() ? $this->time($last->created_at, $country) : null]];
            }, array_keys($this->rules->moments)),
            'form' => $check?->id, 'note' => $note === null ? null : [...$note->body, 'kind' => $note->kind, 'at' => $this->time($note->created_at, $country)],
            'added' => array_values($lines->where('kind', 'added')->map(fn (TheatreLine $l): array => ['id' => $l->id, 'words' => $l->body['words'], 'by' => $l->body['staff'], 'at' => $this->time($l->created_at, $country)])->all()),
            'consents' => array_values($forms->where('kind', 'consent')->map(fn (TheatreForm $f): array => ['id' => $f->id, 'lang' => $f->lang, 'title' => $this->languages->languages[$f->lang], 'words' => $f->body['words']])->all()), 'languages' => $this->languages->languages,
            'steps' => array_values($lines->reverse()->map(fn (TheatreLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'moment' => $l->moment, 'words' => $this->say($l), 'by' => $l->body['staff'], 'at' => $this->time($l->created_at, $country)])->all()),
            'things' => app(TheatreStockDesk::class)->on($centre) ? array_values(TheatreUse::query()->where('case_id', $c->id)->whereNull('undone_at')->where('way', 'stays')->orderBy('created_at')->orderBy('id')->get()->map(fn (TheatreUse $u): string => trim(($u->amount > 1 ? "{$u->amount} x " : '').ShelfItem::query()->whereKey($u->item_id)->firstOrFail()->title().(($b = ShelfStock::query()->whereKey($u->stock_id)->firstOrFail()->batch) === '' ? '' : ", batch {$b}").($u->serial === '' ? '' : ", number {$u->serial}")))->all()) : null,
            'numbers' => app(MonitorDesk::class)->on($centre), 'sleep' => app(SleepDesk::class)->on($centre), 'count' => app(CountPages::class)->short($c, $centre), 'surgeons' => $this->surgeons(), 'me' => $me->id, 'can' => ['yes' => $me->may(Ability::TakeConsent), 'check' => $me->may(Ability::CheckTheatre), 'note' => $me->may(Ability::WriteOperationNote), 'keep' => $me->may(Ability::KeepTheatre)],
        ];
    }

    /** @return list<array{id: string, what: string, day: string, signed: bool}> For the page of a stay */
    public function ofStay(string $stay, StaffMember $me, Centre $centre): array
    {
        if (! $me->may(Ability::SeeTheatre) || ! $this->desk->on($centre)) {
            return [];
        }

        return array_values(TheatreCase::query()->whereNull('off_at')->where('patient_id', Stay::query()->findOrFail($stay)->patient_id)->orderByDesc('day')->limit(5)->get()->map(fn (TheatreCase $c): array => ['id' => $c->id, 'what' => $c->what, 'day' => $c->day, 'signed' => $c->closed_at !== null])->all());
    }

    /** @return array<string, mixed> */
    public function forms(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');

        return ['me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteTheatreForms), 'sign' => $me->may(Ability::SignTheatreForms)], 'most' => $this->rules->number('items'), 'languages' => $this->languages->languages,
            'forms' => array_values(TheatreForm::query()->whereNull('off_at')->orderBy('kind')->orderByRaw('signed_at is null desc')->orderBy('lang')->get()->map(fn (TheatreForm $f): array => ['id' => $f->id, 'kind' => $f->kind, 'lang' => $f->lang, 'title' => $f->kind === 'check' ? 'The safety check' : "Consent, {$this->languages->languages[$f->lang]}", 'words' => $f->body['words'] ?? '', 'moments' => $f->body['moments'] ?? null, 'by' => (string) $names->get($f->made_by), 'byId' => $f->made_by, 'at' => $this->time($f->created_at, $country), 'signed' => $f->signed_at === null ? null : ['by' => (string) $names->get($f->signed_by), 'at' => $this->time($f->signed_at, $country)]])->all())];
    }

    /**
     * @param  Collection<int, TheatreLine>  $lines
     * @return array{said: string, marked: string, checks: list<string>, written: 'none'|'note'|'signed'}
     */
    private function state(TheatreCase $c, Collection $lines): array
    {
        return ['said' => $this->desk->said($c, $lines), 'marked' => $this->desk->marked($c, $lines), 'checks' => array_map(fn (string $m): string => $this->desk->moment($c, $lines, $m), array_keys($this->rules->moments)), 'written' => $c->closed_at !== null ? 'signed' : ($lines->contains('kind', 'note') ? 'note' : 'none')];
    }

    /**
     * What this person has said at home, for the doctor before the talk.
     *
     * @param  Collection<int, TheatreLine>  $lines
     * @return ?array{id: string, read: ?string, no: bool, words: string, tell: int, unseen: bool, asks: int}
     */
    private function home(TheatreCase $c, Collection $lines): ?array
    {
        $o = $c->operation_id === null ? null : Operation::query()->find($c->operation_id);

        if ($o === null) {
            return null;
        }

        $said = BeforeDesk::lines($o);
        $s = app(BeforePages::class)->state($o, OperationSheet::query()->findOrFail($o->sheet_id), $said);
        $no = $said->where('kind', 'no')->last();
        $yes = $lines->where('kind', 'yes')->last();
        // A no from before the talk is history once the person has said yes to a doctor.
        $counts = $s['no'] && ($yes === null || $no === null || $no->created_at->gt($yes->created_at));

        return ['id' => $o->id, 'read' => $s['read'], 'no' => $counts, 'words' => $counts ? (string) ($no?->body['words'] ?? '') : '', 'tell' => $s['tell'], 'unseen' => $s['unseen'] !== null, 'asks' => $s['asks']];
    }

    private function say(TheatreLine $l): string
    {
        $b = $l->body;

        return match ($l->kind) {
            'yes' => "{$b['name']}: {$b['what']}, {$this->rules->sides[$b['side']]}", 'back' => trim("{$b['by']}. {$b['words']}"), 'without' => "{$b['why']} Second person: {$b['second']}", 'mark' => $this->rules->sides[$b['side']], 'unmark', 'added' => (string) $b['words'], 'on' => (string) $b['why'],
            'changed' => $b['other'] ? "{$b['from']}, {$this->rules->sides[$b['fromSide']]}. Now: {$b['to']}, {$this->rules->sides[$b['toSide']]}" : 'Time or surgeon', 'check' => $b['open'] > 0 ? "{$b['open']} not right" : 'All right', default => '',
        };
    }

    /**
     * People for whom an operation can be added: prepared at home, here now, or in the emergency department.
     *
     * @return list<array{from: string, id: string, name: string, about: string, what: string}>
     */
    private function free(Centre $centre, StaffMember $me, Country $country): array
    {
        $out = [];
        $taken = TheatreCase::query()->whereNull('off_at')->whereNotNull('operation_id')->pluck('operation_id');
        $plans = StayPlan::query()->with('patient')->whereIn('state', ['planned', 'here'])->where('day', '>=', $country->today()->subDays(30)->toDateString())->get()->keyBy('id');
        $sheets = OperationSheet::query()->pluck('name', 'id');

        foreach (Operation::query()->whereNull('off_at')->whereNotIn('id', $taken)->whereIn('plan_id', $plans->keys())->orderByRaw('at is null')->orderBy('at')->limit(100)->get() as $o) {
            $p = $plans->firstOrFail('id', $o->plan_id);
            $this->gate->shows($centre, $me, $p->ward_id) && $out[] = ['from' => 'operation', 'id' => $o->id, 'name' => $p->patient->name(), 'about' => "file {$p->patient->file_number}, prepared at home", 'what' => (string) $sheets->get($o->sheet_id)];
        }

        foreach (Stay::query()->with('patient')->whereIn('state', ['asked', 'in'])->orderBy('number')->limit(200)->get() as $s) {
            $this->gate->shows($centre, $me, $s->ward_id) && $out[] = ['from' => 'stay', 'id' => $s->id, 'name' => $s->patient->name(), 'about' => "file {$s->patient->file_number}, in hospital", 'what' => ''];
        }

        foreach (Arrival::query()->where('state', 'on')->orderBy('number')->limit(100)->get() as $a) {
            $out[] = ['from' => 'arrival', 'id' => $a->id, 'name' => $a->name(), 'about' => "number {$a->number}, emergency department", 'what' => ''];
        }

        return $out;
    }

    /** @return list<array{id: string, name: string}> */
    private function surgeons(): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->orderBy('name')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::Operate))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    /**
     * Operations of the last days: with all three checks in time, and with one that was late, left out or not finished.
     *
     * @return array{labels: list<string>, full: list<int>, part: list<int>}
     */
    private function chart(Country $country): array
    {
        $days = array_map(fn (int $n): Carbon => $country->today()->subDays($n), array_reverse(range(0, $this->rules->number('days') - 1)));
        $cases = TheatreCase::query()->whereNull('off_at')->where('day', '>=', $days[0]->toDateString())->whereIn('id', TheatreLine::query()->where('moment', 'leave')->select('case_id'))->get();
        $lines = TheatreLine::query()->whereIn('case_id', $cases->modelKeys())->whereNotNull('moment')->orderBy('id')->get()->toBase()->groupBy('case_id');
        [$full, $part] = $cases->toBase()->partition(fn (TheatreCase $c): bool => array_unique($this->state($c, $lines->get($c->id) ?? new Collection)['checks']) === ['done']);
        $on = fn (Collection $of): array => array_map(fn (Carbon $d): int => $of->where('day', $d->toDateString())->count(), $days);

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'full' => $on($full), 'part' => $on($part)];
    }

    /**
     * @param  array<array-key, mixed>  $patients
     * @return array<string, ?string> Ward of whoever is here now
     */
    private function wards(array $patients): array
    {
        return Stay::query()->whereIn('state', ['asked', 'in'])->whereIn('patient_id', $patients)->pluck('ward_id', 'patient_id')->all();
    }

    private function time(?Carbon $at, Country $country): ?string
    {
        return $at?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
