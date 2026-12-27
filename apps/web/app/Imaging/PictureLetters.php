<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Plain\PlainReport;
use App\Plain\PlainRules;
use App\Refusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What a patient reads about a picture. Only after a doctor has read the report, and in the words of that doctor. */
final readonly class PictureLetters
{
    public function __construct(private ImageReading $reading, private PlainRules $rules, private Messenger $messenger, private Looks $looks, private ActivityLog $log) {}

    /**
     * @param  array{head: string, words: string, next: string, nextOn: ?string, lang: string, whole: bool, told: bool, tell: bool, version: int}  $said
     * @return bool Did a message go out?
     */
    public function show(ImageOrder $order, array $said, Centre $centre, StaffMember $me): bool
    {
        $dated = $this->rules->nexts[$said['next']]['dated'];
        $dated && ($said['nextOn'] === null || $said['nextOn'] < Country::of($centre->country)->today()->toDateString()) && throw ValidationException::withMessages(['nextOn' => 'Choose a day from today on.']);

        DB::transaction(function () use ($order, $said, $dated, $me): void {
            $now = ImageOrder::query()->lockForUpdate()->findOrFail($order->id);
            $report = PictureReport::query()->find($now->report_id) ?? throw new Refusal('There is no report yet.');
            $report->version === $said['version'] || throw new Refusal('There is a newer report. Read that one first.');
            $this->reading->isHeld($now) && throw new Refusal('The radiologist is looking at this report again. Wait for the new one.');
            // A finding that cannot wait is acted on first, and nobody reads it alone on a phone.
            $now->call === 'open' && throw new Refusal('This cannot wait. First write what happens now, then tell the patient.');
            ($report->urgent || $said['head'] === 'talk') && ! $said['told'] && throw ValidationException::withMessages(['told' => 'Tell the patient yourself first. Nobody should read this alone on a phone.']);
            $report->urgent && $said['head'] === 'well' && throw ValidationException::withMessages(['head' => 'The radiologist says that this cannot wait. Choose one of the other two.']);
            $this->close($now);
            PictureLetter::create(['order_id' => $now->id, 'report_id' => $report->id, 'head' => $said['head'], 'words' => $said['words'], 'next' => $said['next'], 'next_on' => $dated ? $said['nextOn'] : null, 'lang' => $said['lang'], 'whole' => $said['whole'], 'shown_by' => $me->id]);
            $now->update(['report_seen_at' => $now->report_seen_at ?? now(), 'report_seen_by' => $now->report_seen_by ?? $me->id]);
            ImageLine::create(['order_id' => $now->id, 'words' => 'Shown to the patient'.($said['told'] ? ', who has heard it in person' : ''), 'actor' => $me->name]);
            $this->log->centre($me, 'imaging.shown', ['person' => $order->patient->name()], patientId: $now->patient_id);
        });

        if (! $said['tell'] || ! $this->sees($order)) {
            return false;
        }

        try {
            $this->messenger->toPatient('result_here', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me')], $this->person($order));

            return true;
        } catch (Refusal) {
            // No phone number, or no messages wanted.
            return false;
        }
    }

    public function hide(ImageOrder $order, StaffMember $me): void
    {
        DB::transaction(function () use ($order, $me): void {
            $this->close($order) > 0 && ImageLine::create(['order_id' => $order->id, 'words' => 'Taken back, the patient does not see it any more', 'actor' => $me->name]);
        });
    }

    /** Is there an account that may see what the centre writes about this person? */
    public function sees(ImageOrder $order): bool
    {
        return CareLink::query()->with('person')->where(['patient_id' => $this->person($order)->id, 'sees_all' => true])->get()->contains(fn (CareLink $l): bool => $l->seesAll());
    }

    /**
     * For the account of a patient. A report that is looked at again shows only that.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $link, string $who, Patient $patient, Centre $centre, ?string $only = null): array
    {
        $orders = ImageOrder::query()->whereIn('patient_id', CareBook::files($patient))->whereNotNull('report_id')->when($only !== null, fn ($q) => $q->whereKey($only))->latest('done_at')->limit(60)->get()->keyBy('id');
        $letters = PictureLetter::query()->whereIn('order_id', $orders->keys()->all())->whereNull('gone_at')->latest()->get();
        $names = StaffMember::query()->pluck('name', 'id');
        $zone = Country::of($centre->country)->timezone;
        $rows = [];

        foreach ($letters as $l) {
            $o = $orders[$l->order_id];

            if ($l->report_id !== $o->report_id) {
                continue;
            }

            $again = $this->reading->isHeld($o);
            $report = $l->whole && ! $again ? PictureReport::query()->find($l->report_id) : null;
            $rows[] = [
                'link' => $link, 'id' => $o->id, 'who' => $who, 'centre' => $this->looks->of($centre)->messageName(), 'phone' => PlainReport::phone(), 'title' => $o->about['exam'], 'side' => $o->side, 'day' => $o->done_at?->copy()->setTimezone($zone)->toDateString(), 'again' => $again, 'fresh' => $l->opened_at === null,
                'head' => $again ? null : $l->head, 'next' => $again ? null : $l->next, 'nextOn' => $again ? null : $l->next_on, 'advice' => $again ? '' : $l->words, 'lang' => $l->lang, 'by' => (string) $names->get($l->shown_by),
                'report' => $report === null ? null : ['seen' => $report->body['seen'], 'conclusion' => $report->body['conclusion'], 'by' => (string) $names->get($report->signed_by), 'title' => $report->title],
            ];
        }

        return $rows;
    }

    /** Opening it is what the doctor sees as "opened". */
    public function opened(string $order): void
    {
        PictureLetter::query()->where('order_id', $order)->whereNull('gone_at')->whereNull('opened_at')->update(['opened_at' => now()]);
    }

    private function close(ImageOrder $order): int
    {
        return PictureLetter::query()->where('order_id', $order->id)->whereNull('gone_at')->update(['gone_at' => now()]);
    }

    /** The file that counts, when two were put together. */
    private function person(ImageOrder $order): Patient
    {
        return $order->patient->merged_into === null ? $order->patient : Patient::query()->withoutGlobalScope('real')->findOrFail($order->patient->merged_into);
    }
}
