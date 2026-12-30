<?php

declare(strict_types=1);

namespace App\LocalRules;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Country\CountryKit;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Patients\Patient;
use Illuminate\Support\Facades\DB;

final readonly class LocalPages
{
    public function __construct(private RegisterDesk $register, private CountryKit $kit) {}

    /** @return array<string, mixed> The centre and the rules of its country */
    public function centre(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $keeps = $me->may(Ability::KeepRegister);
        $done = Visit::query()->where('state', VisitState::Done)->oldest('starts_at')->first(['starts_at']);

        return [
            'country' => $country->title, 'today' => $country->today()->toDateString(), 'council' => ['name' => $country->offices['council']['name'], 'link' => $country->offices['council']['link'], 'example' => $country->offices['council']['example']],
            'people' => $keeps ? $this->register->rows($centre, $me) : null, 'shut' => $this->kit->shut($country), 'papers' => LocalPaper::query()->whereNull('back_at')->count(),
            'forms' => array_values(CountryForm::inUse($centre->country)->get()->map(fn (CountryForm $f): array => ['id' => $f->id, 'title' => $f->title, 'who' => $f->who, 'source' => $f->source, 'expert' => (string) $f->expert_is, 'on' => (string) $f->read_on])->all()),
            // Null: not the first practice of its country.
            'pilot' => DB::table('country_pilots')->where('for_centre_id', $centre->id)->whereNull('off_at')->exists() ? [
                'visit' => $done === null ? null : $done->starts_at->copy()->setTimezone($country->timezone)->toDateString(), 'visits' => Visit::query()->where('state', VisitState::Done)->count(),
                'care' => DB::table('hospital_cares as c')->join('hq_members as m', 'm.id', '=', 'c.hq_member_id')->where('c.for_centre_id', $centre->id)->whereNull('m.ended_at')->whereRaw('c.id = (select max(id) from hospital_cares where for_centre_id = c.for_centre_id)')->value('m.name'),
                'next' => DB::table('hospital_talks')->where('for_centre_id', $centre->id)->orderByDesc('created_at')->value('next_on'),
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function patient(Patient $p, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');

        return [
            'patient' => ['id' => $p->id, 'name' => $p->name(), 'born' => $p->birth_date, 'file' => $p->file_number, 'unchecked' => $p->unchecked], 'country' => $country->title, 'today' => $country->today()->toDateString(),
            'forms' => array_values(CountryForm::inUse($centre->country)->get()->map(fn (CountryForm $f): array => ['id' => $f->id, 'title' => $f->title, 'who' => $f->who, 'source' => $f->source, 'fields' => $f->fields, 'may' => PaperDesk::may($me, $f)])->all()),
            'papers' => array_values(LocalPaper::query()->where('patient_id', $p->id)->orderByDesc('created_at')->orderByDesc('number')->limit(100)->get()->toBase()->map(fn (LocalPaper $x): array => ['id' => $x->id, 'number' => $x->number, 'title' => $x->body['title'], 'by' => (string) $names->get($x->made_by), 'at' => $x->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'back' => $x->back_at !== null])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function paper(string $id, Centre $centre, StaffMember $me): array
    {
        $x = LocalPaper::query()->findOrFail($id);
        $zone = Country::of($centre->country)->timezone;

        return ['id' => $x->id, 'number' => $x->number, 'patient' => $x->patient_id, 'body' => $x->body, 'at' => $x->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i'), 'mayBack' => $x->back_at === null && ($x->made_by === $me->id || $me->may(Ability::SignLocalAsDoctor)),
            'back' => $x->back_at === null ? null : ['at' => $x->back_at->copy()->setTimezone($zone)->format('Y-m-d H:i'), 'by' => (string) StaffMember::query()->find($x->back_by)?->name, 'why' => (string) $x->back_why]];
    }
}
