<?php

declare(strict_types=1);

namespace App\Theatre;

use App\Activity\ActivityLog;
use App\BeforeOperation\BeforeRules;
use App\Centres\StaffMember;
use App\Refusal;
use App\Wards\WardBook;

/** The words of a consent and the lines of the safety check. The hospital writes them, another doctor signs. */
final readonly class TheatreFormDesk
{
    public function __construct(private WardBook $book, private BeforeRules $languages, private ActivityLog $log) {}

    /**
     * @param  'consent'|'check'  $kind
     * @param  array<string, mixed>  $body
     */
    public function save(string $kind, string $lang, array $body, StaffMember $me): TheatreForm
    {
        return $this->book->alone(function () use ($kind, $lang, $body, $me): TheatreForm {
            TheatreForm::query()->where(['kind' => $kind, 'lang' => $lang])->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $form = TheatreForm::create(['kind' => $kind, 'lang' => $lang, 'replaces_id' => $this->counts($kind, $lang)?->id, 'body' => $body, 'made_by' => $me->id]);
            $this->log->centre($me, 'theatre.form_written', ['what' => $this->name($form)]);

            return $form;
        });
    }

    public function sign(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $form = TheatreForm::query()->whereNull('off_at')->findOrFail($id);
            $form->signed_at === null || throw new Refusal('This is signed already.');
            $form->made_by !== $me->id || throw new Refusal('Another doctor has to read and sign what you wrote.');
            $this->counts($form->kind, $form->lang)?->update(['off_by' => $me->id, 'off_at' => now()]);
            $form->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'theatre.form_signed', ['what' => $this->name($form)]);
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $form = TheatreForm::query()->whereNull('off_at')->findOrFail($id);
            $form->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'theatre.form_off', ['what' => $this->name($form)]);
        });
    }

    /** @param  'consent'|'check'  $kind */
    public function counts(string $kind, string $lang = 'en'): ?TheatreForm
    {
        return TheatreForm::query()->where(['kind' => $kind, 'lang' => $lang])->whereNotNull('signed_at')->whereNull('off_at')->first();
    }

    private function name(TheatreForm $form): string
    {
        return $form->kind === 'check' ? 'the safety check' : "the words of a consent in {$this->languages->languages[$form->lang]}";
    }
}
