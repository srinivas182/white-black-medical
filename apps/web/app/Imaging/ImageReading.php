<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\NoteHelp\NoteHelper;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The report about a picture. A person reads the picture somewhere else, on a licensed screen, and writes it down here.
 * The computer finds nothing in a picture and measures nothing. It only looks if the words fit the order.
 */
final readonly class ImageReading
{
    public const string UPDATE = 'image-reports';

    public function __construct(private ImageRules $rules, private ImageHands $hands, private ActivityLog $log, private Updates $updates, private Messenger $messenger, private Looks $looks, private RoleBook $roles, private NoteHelper $helper) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(ImageBook::UPDATE, $centre);
    }

    /** A radiologist reads everything. Who may make an ultrasound as a doctor or midwife writes down what was seen in it. */
    public static function mayReport(StaffMember $me, string $kind): bool
    {
        return in_array('radiologist', $me->roles, true) || ($kind === 'sono' && array_intersect($me->roles, ['doctor-and-solo-gp', 'midwife']) !== []);
    }

    /** So that two people do not read the same one. After a while somebody else can take it. */
    public function take(ImageOrder $order, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $me): void {
            $now = $this->lock($order, $me);
            $now->reading === 'else' && throw new Refusal('The report of this one comes from outside. Put it back on the list first.');

            if ($now->reader_id !== $me->id) {
                // The words of somebody else are not mine.
                $now->update(['reader_id' => $me->id, 'read_draft' => null]);
                $this->wrote($now, $now->report_id === null ? 'Is being read' : 'The report is being looked at again', $me->name);
            }

            $now->update(['reader_at' => now(), 'reading' => $now->reading ?? 'wait']);
        });
    }

    public function leave(ImageOrder $order, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $me): void {
            $now = $this->mine($order, $me);
            $now->update(['reader_id' => null, 'reader_at' => null, 'read_draft' => null]);
            $this->wrote($now, 'Put back, nothing was signed', $me->name);
        });
    }

    /** @param  array{seen: string, conclusion: string, limits: string}  $words */
    public function keep(ImageOrder $order, array $words, StaffMember $me): void
    {
        DB::transaction(fn () => $this->mine($order, $me)->update(['read_draft' => $words, 'reader_at' => now()]));
    }

    /**
     * @param  array{seen: string, conclusion: string, limits: string, compared: list<string>, urgent: bool, readOn: string, registration: string, why: string, help: ?string, version: int, sure: bool}  $said
     * @return list<string> What does not fit, and needs a second look first
     */
    public function sign(ImageOrder $order, array $said, Centre $centre, StaffMember $me): array
    {
        isset($this->rules->report['readOn'][$said['readOn']]) && ($said['readOn'] !== 'live' || $order->kind === 'sono') || throw ValidationException::withMessages(['readOn' => 'Choose where you have read it.']);

        return DB::transaction(function () use ($order, $said, $centre, $me): array {
            $now = $this->mine($order, $me);
            $old = $now->report_id === null ? null : PictureReport::query()->findOrFail($now->report_id);
            ($old->version ?? 0) === $said['version'] || throw new Refusal('There is a newer report. Look at it first.');
            $old !== null && mb_strlen($said['why']) < 5 && throw ValidationException::withMessages(['why' => 'Write what was wrong, or what is new.']);
            $earlier = $this->earlier($now);
            $chosen = array_intersect_key($earlier, array_flip($said['compared']));
            count($chosen) === count(array_unique($said['compared'])) || throw new Refusal('One of the older pictures does not belong to this patient.');
            $doubts = $said['sure'] ? [] : $this->doubts($now, $said, $earlier, $chosen);

            if ($doubts !== []) {
                return $doubts;
            }

            $report = PictureReport::create([
                'order_id' => $now->id, 'version' => ($old->version ?? 0) + 1, 'urgent' => $said['urgent'], 'read_on' => $said['readOn'], 'why' => $old === null ? null : $said['why'], 'signed_by' => $me->id, 'registration' => $said['registration'],
                'body' => ['seen' => $said['seen'], 'conclusion' => $said['conclusion'], 'limits' => $said['limits'], 'compared' => array_map(fn (string $id, string $words): array => ['id' => $id, 'words' => $words], array_keys($chosen), $chosen)],
                'drafted' => $this->helper->wasTaken($said['help'], $now->patient, $me, $now->id), 'title' => $this->roles->title(in_array('radiologist', $me->roles, true) ? 'radiologist' : (in_array('doctor-and-solo-gp', $me->roles, true) ? 'doctor-and-solo-gp' : 'midwife')),
            ]);
            // Whoever asked for it and wrote the report knows it already.
            $own = $now->ordered_by === $me->id;
            $now->update([
                'reading' => 'out', 'report_id' => $report->id, 'reported_at' => now(), 'reader_id' => null, 'reader_at' => null, 'read_draft' => null, 'holder_id' => null, 'holder_at' => null,
                'call' => $said['urgent'] ? ($own ? 'done' : 'open') : '', 'called_at' => $said['urgent'] && $own ? now() : null, 'report_seen_at' => $own ? now() : null, 'report_seen_by' => $own ? $me->id : null,
            ]);
            $this->wrote($now, ($old === null ? 'Report signed' : "Report corrected, version {$report->version}. {$said['why']}").($said['urgent'] ? '. It cannot wait' : ''), $me->name);
            $said['help'] === null || $this->helper->reported($said['help'], $now, $report, $me);
            // What the patient has read belonged to the old words.
            PictureLetter::query()->where('order_id', $now->id)->whereNull('gone_at')->update(['gone_at' => now()]);
            $this->log->centre($me, 'imaging.report', ['person' => $now->patient->name()], patientId: $now->patient_id);

            if ($said['urgent'] && ! $own) {
                $this->hands->start($now, $centre);
            } elseif ($old !== null && ! $own) {
                $doctor = StaffMember::query()->whereKey($now->ordered_by)->where('status', 'active')->first();
                $doctor === null || $doctor->phone === '' || $this->messenger->toStaff('result_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.imaging.order', $now->id)], $doctor->phone);
            }

            return [];
        });
    }

    /** The doctor has read it, and says what happens now. */
    public function seen(ImageOrder $order, string $words, int $version, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $words, $version, $me): void {
            [$now, $report] = $this->signed($order, $version);
            $now->call === 'open' && $report->signed_by === $me->id && throw new Refusal('You signed it. Somebody who looks after the patient has to confirm it, or you call.');
            $now->call === 'open' && mb_strlen($words) < 3 && throw ValidationException::withMessages(['words' => 'Write what happens now, in a few words.']);
            $now->update(['report_seen_at' => $now->report_seen_at ?? now(), 'report_seen_by' => $now->report_seen_by ?? $me->id, ...($now->call === 'open' ? ['call' => 'done', 'called_at' => now()] : [])]);
            $this->wrote($now, 'Report read by the care team'.($words === '' ? '' : ". {$words}"), $me->name);
        });
    }

    /** The radiologist called somebody about it. Also a doctor outside, who has no account here. */
    public function phoned(ImageOrder $order, string $who, bool $reached, int $version, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $who, $reached, $version, $me): void {
            [$now] = $this->signed($order, $version);
            $now->call === 'open' || throw new Refusal('Somebody has confirmed it already.');
            $reached && $now->update(['call' => 'done', 'called_at' => now()]);
            $this->wrote($now, $reached ? "Told {$who} on the phone. Name and finding were read back" : "Not reached: {$who}", $me->name);
        });
    }

    /** Off the list: somebody outside writes the report. */
    public function elsewhere(ImageOrder $order, string $who, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $who, $me): void {
            $now = ImageOrder::query()->lockForUpdate()->findOrFail($order->id);
            ($now->state !== 'done' || $now->report_id !== null) && throw new Refusal('This one is not on the list any more.');
            $now->update(['reading' => 'else', 'reader_id' => null, 'reader_at' => null, 'read_draft' => null]);
            $this->wrote($now, "The report comes from outside: {$who}", $me->name);
        });
    }

    public function back(ImageOrder $order, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $me): void {
            $now = ImageOrder::query()->lockForUpdate()->findOrFail($order->id);
            ($now->state !== 'done' || $now->report_id !== null || $now->reading === 'wait') && throw new Refusal('This one is on the list already, or has a report.');
            $now->update(['reading' => 'wait']);
            $this->wrote($now, 'On the list to read', $me->name);
        });
    }

    /** Pictures of the last days that were made before this list was there. */
    public function bring(StaffMember $me): int
    {
        return DB::transaction(function () use ($me): int {
            $old = ImageOrder::query()->where('state', 'done')->whereNull('reading')->where('done_at', '>=', now()->subDays($this->rules->report['bringDays']))->limit(500)->lockForUpdate()->get();

            foreach ($old as $o) {
                $o->update(['reading' => 'wait']);
                $this->wrote($o, 'On the list to read', $me->name);
            }

            return $old->count();
        });
    }

    /** @return array<string, string> Older pictures of the same patient, the newest first: id and words */
    public function earlier(ImageOrder $order): array
    {
        $zone = Country::of((string) Centre::query()->whereKey($order->centre_id)->value('country'))->timezone;

        return ImageOrder::query()->whereIn('patient_id', CareBook::files($order->patient))->where('state', 'done')->whereKeyNot($order->id)->where('done_at', '<', $order->done_at)->latest('done_at')->limit(30)->get()
            ->mapWithKeys(fn (ImageOrder $o): array => [$o->id => $o->about['exam'].($o->side === '' ? '' : ", {$o->side}").', '.$o->done_at?->copy()->setTimezone($zone)->format('j M Y')])->all();
    }

    /**
     * Slips of the tongue and of the finger. Nothing here is about the illness.
     *
     * @param  array{seen: string, conclusion: string, urgent: bool, ...}  $said
     * @param  array<string, string>  $earlier
     * @param  array<string, string>  $chosen
     * @return list<string>
     */
    private function doubts(ImageOrder $order, array $said, array $earlier, array $chosen): array
    {
        $doubts = [];
        $words = mb_strtolower("{$said['seen']} {$said['conclusion']}");
        $has = fn (string $w): bool => preg_match("/\\b{$w}\\b/u", $words) === 1;

        foreach ([['left', 'right'], ['right', 'left']] as [$side, $other]) {
            $order->side === $side && $has($other) && ! $has($side) && $doubts[] = "The order says {$side}, your words only say {$other}.";
        }

        // Whoever says "left" above and "right" below has mixed up one of them.
        $in = fn (string $text): array => array_values(array_filter(['left', 'right'], fn (string $w): bool => preg_match("/\\b{$w}\\b/iu", $text) === 1));
        [$a, $b] = [$in($said['seen']), $in($said['conclusion'])];
        $order->side === '' && count($a) === 1 && count($b) === 1 && $a !== $b && $doubts[] = "Above you write {$a[0]}, in the conclusion {$b[0]}.";
        $same = $earlier === [] || $chosen !== [] ? null : ImageOrder::query()->whereKey(array_keys($earlier))->where('exam_id', $order->exam_id)->latest('done_at')->value('id');
        is_string($same) && $doubts[] = "There is an older picture of the same part: {$earlier[$same]}. You have not compared it.";

        return $doubts;
    }

    private function lock(ImageOrder $order, StaffMember $me): ImageOrder
    {
        $now = ImageOrder::query()->with('patient')->lockForUpdate()->findOrFail($order->id);
        $now->state === 'done' || throw new Refusal('This picture is not made yet.');
        self::mayReport($me, $now->kind) || throw new Refusal('A radiologist writes this report.');
        $this->isHeld($now) && $now->reader_id !== $me->id && throw new Refusal('A colleague reads this one now.');

        return $now;
    }

    public function isHeld(ImageOrder $order): bool
    {
        return $order->reader_id !== null && $order->reader_at?->gt(now()->subMinutes($this->rules->report['heldMinutes'])) === true;
    }

    private function mine(ImageOrder $order, StaffMember $me): ImageOrder
    {
        $now = $this->lock($order, $me);

        return $now->reader_id === $me->id ? $now : throw new Refusal('This one is not with you any more. Take it again from the list.');
    }

    /** @return array{ImageOrder, PictureReport} */
    private function signed(ImageOrder $order, int $version): array
    {
        $now = ImageOrder::query()->lockForUpdate()->findOrFail($order->id);
        $report = PictureReport::query()->find($now->report_id) ?? throw new Refusal('There is no report yet.');

        return $report->version === $version ? [$now, $report] : throw new Refusal('There is a newer report. Read that one first.');
    }

    private function wrote(ImageOrder $order, string $words, string $actor): void
    {
        ImageLine::create(['order_id' => $order->id, 'words' => $words, 'actor' => $actor]);
    }
}
