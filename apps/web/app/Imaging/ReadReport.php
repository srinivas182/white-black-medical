<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\Connections;
use App\Country\Country;
use App\NoteHelp\HelpReport;
use App\NoteHelp\NoteHelper;
use App\Plain\PlainReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What waits for a report, what came out, and what a doctor still has to read. */
final readonly class ReadReport
{
    public function __construct(private ImageRules $rules, private ImageReading $reading, private ImageHands $hands, private PictureLetters $letters, private Connections $connections, private NoteHelper $helper, private HelpReport $help, private PlainReport $plain) {}

    /** For the menu. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $this->mayRead($me)) {
            return $me->may(Ability::FollowUp) ? 0 : $this->toRead($centre, $me);
        }

        return $this->reading->on($centre) ? $this->list($me)->count() + $this->unheard($me)->count() : 0;
    }

    /**
     * New reports for this doctor, and findings that cannot wait and stand with this person.
     *
     * @param  list<string>  $for  Colleagues for whom this person stands in
     */
    public function toRead(Centre $centre, StaffMember $me, array $for = []): int
    {
        return $this->mine($me, $for)->where(fn (Builder $q) => $q->where('call', '<>', 'open')->orWhere('holder_id', $me->id))->count();
    }

    /** @return array<string, mixed> The page of the radiologist */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $rows = $this->list($me)->with('patient')->orderByDesc('urgent')->oldest('done_at')->limit(200)->get();
        $files = ImageFile::query()->whereIn('order_id', $rows->modelKeys())->whereNull('hidden_at')->toBase()->selectRaw('order_id, count(*) as n')->groupBy('order_id')->pluck('n', 'order_id');
        $before = $this->before($rows);
        $first = $rows->first();
        $unheard = $this->unheard($me)->with('patient')->oldest('reported_at')->limit(50)->get();
        $last = PictureReport::query()->where('signed_by', $me->id)->latest()->limit(8)->get();
        $pictures = ImageOrder::query()->with('patient')->whereKey($last->pluck('order_id')->unique()->all())->get()->keyBy('id');

        return [
            'rows' => array_values($rows->map(fn (ImageOrder $o): array => $this->row($o, $country, [
                'files' => (int) ($files[$o->id] ?? 0), 'older' => $before[$o->id] ?? 0, 'reader' => $this->reading->isHeld($o) ? ($o->reader_id === $me->id ? 'me' : (string) $names->get((string) $o->reader_id)) : null,
            ]))->all()),
            'unheard' => array_values($unheard->map(fn (ImageOrder $o): array => $this->row($o, $country, ['holder' => (string) $names->get((string) $o->holder_id), 'since' => (int) ($o->reported_at ?? now())->diffInMinutes(now())]))->all()),
            'last' => array_values($last->filter(fn (PictureReport $r): bool => $pictures->has($r->order_id))->map(fn (PictureReport $r): array => ['id' => $r->order_id, 'patient' => $pictures[$r->order_id]->patient->name(), 'exam' => $this->exam($pictures[$r->order_id]), 'at' => $this->time($r->created_at, $country), 'version' => $r->version, 'seen' => $pictures[$r->order_id]->report_id === $r->id && $pictures[$r->order_id]->report_seen_at !== null])->all()),
            'numbers' => ['waiting' => $rows->count(), 'urgent' => $rows->where('urgent', true)->count(), 'late' => $rows->filter(fn (ImageOrder $o): bool => $this->isLate($o))->count(), 'oldest' => $first === null ? null : (int) $rows->min('done_at')->diffInMinutes(now()), 'middle' => $this->middle(now()->subDays(30))],
            'weeks' => $this->weeks($country), 'kinds' => array_values($rows->countBy('kind')->sortDesc()->map(fn (int $n, string $k): array => ['name' => $this->rules->kinds[$k]['title'], 'value' => $n])->all()),
            'left' => ImageOrder::query()->where('state', 'done')->whereNull('reading')->where('done_at', '>=', now()->subDays($this->rules->report['bringDays']))->count(),
            'lateHours' => $this->rules->report['lateHours'], 'lateUrgentHours' => $this->rules->report['lateUrgentHours'], 'bringDays' => $this->rules->report['bringDays'], 'viewer' => $this->viewer(),
        ];
    }

    /** @return array<string, mixed> One picture with its older ones, to read and to write */
    public function desk(ImageOrder $order, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $older = $this->reading->earlier($order);
        $orders = ImageOrder::query()->whereKey(array_keys($older))->get()->keyBy('id');
        $reports = PictureReport::query()->whereKey($orders->pluck('report_id')->filter()->all())->get()->keyBy('id');
        $files = ImageFile::query()->whereIn('order_id', [$order->id, ...array_keys($older)])->whereNull('hidden_at')->where('shown', true)->oldest()->get()->groupBy('order_id');
        $of = fn (string $id): array => array_values(($files->get($id) ?? collect())->map(fn (ImageFile $f): string => $f->id)->all());
        $mine = $this->reading->isHeld($order) && $order->reader_id === $me->id;
        $service = $this->helper->on($centre) ? $this->helper->service() : null;
        $open = $mine ? $this->helper->open($order->patient, $me, $order->id) : null;
        $number = PictureReport::query()->where('signed_by', $me->id)->latest()->value('registration') ?? ImageAccept::query()->where('accepted_by', $me->id)->latest()->value('registration');

        return [
            ...$this->row($order, $country), 'reason' => $order->about['reason'], 'from' => trim("{$order->about['from']}, {$order->about['fromNumber']}", ', '), 'askedBy' => (string) StaffMember::query()->whereKey($order->ordered_by)->value('name'),
            'note' => $order->done_words['note'] ?? '', 'sex' => $order->patient->sex, 'files' => $of($order->id), 'mine' => $mine, 'draft' => $mine ? $order->read_draft : null, 'registration' => is_string($number) ? $number : '',
            'older' => array_map(fn (string $id, string $words): array => ['id' => $id, 'words' => $words, 'same' => $orders[$id]->exam_id === $order->exam_id, 'files' => $of($id), 'conclusion' => $reports->get((string) $orders[$id]->report_id)?->body['conclusion']], array_keys($older), $older),
            'report' => $this->report($order, $country), 'viewer' => $this->viewer(), 'mostCompared' => $this->rules->report['mostCompared'],
            'help' => ! $mine || ($service === null && $open === null) ? null : ['ready' => $service !== null, 'practice' => $service === 'test', 'mine' => $open === null ? null : $this->help->view($open)],
        ];
    }

    /** @return array<string, mixed> Beside one picture: the report, who has it, and what the patient sees */
    public function side(ImageOrder $order, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $letter = PictureLetter::query()->where('order_id', $order->id)->whereNull('gone_at')->latest()->first();
        $held = $this->reading->isHeld($order);

        return [
            'on' => $this->reading->on($centre), 'state' => $order->reading, 'reader' => $held ? ($order->reader_id === $me->id ? 'me' : (string) $names->get((string) $order->reader_id)) : null,
            'report' => $this->report($order, $country), 'call' => $order->call, 'holder' => (string) $names->get((string) $order->holder_id), 'mine' => $order->holder_id === $me->id, 'hands' => $this->hands->story($order, $country),
            'seen' => $order->report_seen_at === null ? null : ['by' => (string) $names->get((string) $order->report_seen_by), 'at' => $this->time($order->report_seen_at, $country)],
            'letter' => $letter === null ? null : ['head' => $letter->head, 'next' => $letter->next, 'nextOn' => $letter->next_on, 'advice' => $letter->words, 'lang' => $letter->lang, 'whole' => $letter->whole, 'by' => (string) $names->get($letter->shown_by), 'opened' => $letter->opened_at === null ? null : $this->time($letter->opened_at, $country)],
            'sees' => $order->report_id !== null && $this->letters->sees($order), 'phrases' => $me->may(Ability::ShowResults) ? $this->plain->phrases() : [],
            'may' => ['read' => ImageReading::mayReport($me, $order->kind), 'confirm' => self::mayConfirm($me), 'show' => $me->may(Ability::ShowResults), 'list' => ImageReading::mayReport($me, $order->kind) || $me->may(Ability::SetUpImages)],
        ];
    }

    /** Whoever looks after the patient, not whoever only makes the picture. */
    public static function mayConfirm(StaffMember $me): bool
    {
        return $me->may(Ability::OrderImages) || $me->may(Ability::ShowResults);
    }

    public function mayRead(StaffMember $me): bool
    {
        return ImageReading::mayReport($me, 'xray') || ImageReading::mayReport($me, 'sono');
    }

    /**
     * New reports for the doctor who asked. What cannot wait stands on top.
     *
     * @param  list<string>  $for  Colleagues for whom this person stands in
     * @return list<array<string, mixed>>
     */
    public function fresh(Centre $centre, StaffMember $me, array $for = []): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $orders = $this->mine($me, $for)->with('patient')->orderByRaw("call = 'open' desc")->oldest('reported_at')->limit(50)->get();
        $reports = PictureReport::query()->whereKey($orders->pluck('report_id')->all())->get()->keyBy('id');

        return array_values($orders->map(fn (ImageOrder $o): array => $this->row($o, $country, [
            'conclusion' => $reports[(string) $o->report_id]->body['conclusion'], 'found' => $reports[(string) $o->report_id]->body['seen'], 'version' => $reports[(string) $o->report_id]->version, 'orderedBy' => $o->ordered_by, 'by' => (string) $names->get($reports[(string) $o->report_id]->signed_by), 'since' => (int) ($o->reported_at ?? now())->diffInMinutes(now()),
            'call' => $o->call === 'open', 'holder' => (string) $names->get((string) $o->holder_id), 'mine' => $o->holder_id === $me->id, 'hands' => $o->call === 'open' ? $this->hands->story($o, $country) : [],
        ]))->all());
    }

    /** @return ?array<string, mixed> The version that counts, with the old ones under it */
    private function report(ImageOrder $order, Country $country): ?array
    {
        if ($order->report_id === null) {
            return null;
        }

        $all = PictureReport::query()->where('order_id', $order->id)->orderByDesc('version')->get();
        $names = StaffMember::query()->whereKey($all->pluck('signed_by')->unique()->all())->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $say = fn (PictureReport $r): array => [...$r->body, 'version' => $r->version, 'urgent' => $r->urgent, 'readOn' => $this->rules->report['readOn'][$r->read_on]['words'], 'drafted' => $r->drafted, 'why' => $r->why, 'by' => (string) $names->get($r->signed_by), 'title' => $r->title, 'registration' => $r->registration, 'at' => $this->time($r->created_at, $country)];

        return [...$say($all->firstOrFail()), 'old' => array_values($all->skip(1)->map($say)->all())];
    }

    /** @return Builder<ImageOrder> What this person may read */
    private function list(StaffMember $me): Builder
    {
        return ImageOrder::query()->where(['state' => 'done', 'reading' => 'wait'])->when(! ImageReading::mayReport($me, 'xray'), fn (Builder $q) => $q->where(['kind' => 'sono', 'done_by' => $me->id]));
    }

    /** @return Builder<ImageOrder> Cannot wait, and nobody has confirmed it */
    private function unheard(StaffMember $me): Builder
    {
        return ImageOrder::query()->where('call', 'open')->when(! ImageReading::mayReport($me, 'xray'), fn (Builder $q) => $q->whereIn('report_id', PictureReport::query()->where('signed_by', $me->id)->select('id')));
    }

    /**
     * Not read yet: asked for by this person, by somebody who has left, or it cannot wait.
     *
     * @param  list<string>  $for
     * @return Builder<ImageOrder>
     */
    private function mine(StaffMember $me, array $for = []): Builder
    {
        $query = ImageOrder::query()->whereNotNull('report_id');

        if (! self::mayConfirm($me)) {
            return $query->whereRaw('false');
        }

        // Copied from a letter by the desk, or asked by somebody who is gone: then every doctor sees it.
        $here = StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => self::mayConfirm($m))->modelKeys();
        $own = [$me->id, ...$for];

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where('call', 'open')->where(fn (Builder $q) => $me->may(Ability::ShowResults) ? $q : $q->where('holder_id', $me->id)->orWhere('ordered_by', $me->id)))
            ->orWhere(fn (Builder $q) => $q->whereNull('report_seen_at')->where(fn (Builder $q) => $me->may(Ability::ShowResults) ? $q->whereIn('ordered_by', $own)->orWhereNotIn('ordered_by', $here) : $q->whereIn('ordered_by', $own))));
    }

    /**
     * How many older pictures each patient has.
     *
     * @param  Collection<int, ImageOrder>  $rows
     * @return array<string, int>
     */
    private function before(Collection $rows): array
    {
        $done = ImageOrder::query()->whereIn('patient_id', $rows->pluck('patient_id')->unique()->all())->where('state', 'done')->get(['id', 'centre_id', 'patient_id', 'done_at'])->groupBy('patient_id');

        return $rows->mapWithKeys(fn (ImageOrder $o): array => [$o->id => $done[$o->patient_id]->filter(fn (ImageOrder $x): bool => $x->done_at !== null && $o->done_at !== null && $x->done_at->lt($o->done_at))->count()])->all();
    }

    private function isLate(ImageOrder $o): bool
    {
        return $o->done_at?->lt(now()->subHours($o->urgent ? $this->rules->report['lateUrgentHours'] : $this->rules->report['lateHours'])) === true;
    }

    /** Minutes from the picture to the first report: half of them were faster. */
    private function middle(Carbon $since): ?int
    {
        $n = DB::table('image_reports as r')->join('image_orders as o', 'o.id', '=', 'r.order_id')->where('r.version', 1)->where('r.created_at', '>=', $since)
            ->selectRaw('percentile_disc(0.5) within group (order by extract(epoch from r.created_at - o.done_at)) as s')->value('s');

        return $n === null ? null : (int) round((float) $n / 60);
    }

    /** @return array{labels: list<string>, reports: list<int>, hours: list<float>} */
    private function weeks(Country $country): array
    {
        $many = $this->rules->report['weeks'];
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($many - 1);
        $rows = DB::table('image_reports as r')->join('image_orders as o', 'o.id', '=', 'r.order_id')->where('r.version', 1)->where('r.created_at', '>=', $from->copy()->utc())
            ->selectRaw("date_trunc('week', r.created_at at time zone ?)::date as week, count(*) as n, percentile_disc(0.5) within group (order by extract(epoch from r.created_at - o.done_at)) as s", [$country->timezone])->groupByRaw('1')->get()->keyBy('week');
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $many - 1));

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'reports' => array_map(fn (Carbon $w): int => (int) ($rows->get($w->toDateString())->n ?? 0), $weeks), 'hours' => array_map(fn (Carbon $w): float => round((float) ($rows->get($w->toDateString())->s ?? 0) / 3600, 1), $weeks)];
    }

    /** @return ?array{practice: bool} */
    private function viewer(): ?array
    {
        $on = $this->connections->proven('viewer');

        return $on === null ? null : ['practice' => $on->service === 'test'];
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function row(ImageOrder $o, Country $country, array $more = []): array
    {
        return [
            'id' => $o->id, 'number' => $o->number, 'patientId' => $o->patient->merged_into ?? $o->patient_id, 'patient' => $o->patient->name(), 'age' => (int) Carbon::parse($o->patient->birth_date)->diffInYears(now()), 'exam' => $o->about['exam'], 'kind' => $o->kind, 'side' => $o->side, 'why' => $o->about['reason'],
            'urgent' => $o->urgent, 'at' => $o->done_at === null ? '' : $this->time($o->done_at, $country), 'minutes' => (int) ($o->done_at ?? now())->diffInMinutes(now()), 'late' => $this->isLate($o), ...$more,
        ];
    }

    private function exam(ImageOrder $o): string
    {
        return $o->about['exam'].($o->side === '' ? '' : ", {$o->side}");
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
