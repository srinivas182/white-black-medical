<?php

declare(strict_types=1);

namespace App\LocalRules;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Country\CountryKit;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/**
 * HQ writes the papers of a country, with their source. A second person of HQ types who has read it there. Only then a centre sees it.
 *
 * @phpstan-import-type Field from CountryForm
 */
final readonly class FormBook
{
    public function __construct(private LocalRules $rules, private ActivityLog $log, private CountryKit $kit) {}

    /** @return array<string, mixed> */
    public function page(string $code, HqMember $me): array
    {
        $title = $this->kit->names()[$code] ?? abort(404);
        $pilot = DB::table('country_pilots as p')->join('centres as c', 'c.id', '=', 'p.for_centre_id')->where('p.country', $code)->whereNull('p.off_at')->first(['c.id', 'c.name', 'p.by', 'p.created_at']);
        $built = isset(Country::all()[$code]);

        return [
            'code' => $code, 'title' => $title, 'built' => $built, 'test' => $built && Country::of($code)->test, 'today' => Country::here()->today()->toDateString(), 'kinds' => $this->rules->kinds, 'who' => $this->rules->who, 'mostFields' => $this->rules->number('mostFields'),
            'forms' => array_values(CountryForm::query()->where('country', $code)->orderByRaw('off_at is not null')->orderByRaw('checked_at is not null')->orderByDesc('created_at')->orderBy('id')->limit(100)->get()->map(fn (CountryForm $f): array => [
                'id' => $f->id, 'title' => $f->title, 'who' => $f->who, 'source' => $f->source, 'fields' => $f->fields, 'by' => $f->by, 'mine' => $f->made_by === $me->id, 'replaces' => $f->replaces_id !== null,
                'state' => $f->off_at !== null ? 'off' : ($f->checked_at !== null ? 'used' : 'waits'), 'checked' => $f->checked_at === null ? null : ['by' => $f->checked_by, 'expert' => $f->expert, 'is' => $f->expert_is, 'on' => $f->read_on],
            ])->all()),
            'shut' => $built ? $this->kit->shut(Country::of($code)) : [],
            'pilot' => $pilot === null ? null : ['id' => $pilot->id, 'name' => $pilot->name, 'by' => $pilot->by],
            // Only centres of this installation, and only for its own country.
            'centres' => $pilot !== null || Country::here()->code !== $code ? [] : array_values(Centre::query()->where(['status' => 'active', 'country' => $code])->whereNull('practice_of')->latest()->limit(200)->get(['id', 'name'])->sortBy('name')->map(fn (Centre $c): array => ['id' => $c->id, 'name' => $c->name])->all()),
        ];
    }

    /** @param  array{title: string, who: 'doctor'|'care', source: string, fields: list<array{label: string, kind: string, must: bool, options: list<string>}>, replaces: ?string}  $said */
    public function write(string $code, array $said, HqMember $me): void
    {
        isset($this->kit->names()[$code]) || abort(404);
        $said['replaces'] === null || CountryForm::query()->where('country', $code)->whereNull('off_at')->findOrFail($said['replaces']);
        CountryForm::create(['country' => $code, 'title' => $said['title'], 'who' => $said['who'], 'source' => $said['source'], 'fields' => array_map(fn (array $f, int $n): array => ['key' => "f{$n}", ...$f], $said['fields'], array_keys($said['fields'])), 'replaces_id' => $said['replaces'], 'made_by' => $me->id, 'by' => $me->name]);
        $this->log->hq($me, 'country.form', ['country' => $code, 'title' => $said['title']]);
    }

    public function check(string $code, string $id, string $expert, string $is, string $on, HqMember $me): void
    {
        DB::transaction(function () use ($code, $id, $expert, $is, $on, $me): void {
            $f = CountryForm::query()->where('country', $code)->whereNull('off_at')->lockForUpdate()->findOrFail($id);
            $f->checked_at === null || throw new Refusal('This paper is checked already.');
            $f->made_by !== $me->id || throw new Refusal('You have written it. Another person of HQ has to look at it.');
            $f->update(['checked_id' => $me->id, 'checked_by' => $me->name, 'expert' => $expert, 'expert_is' => $is, 'read_on' => $on, 'checked_at' => now()]);
            // The one before it ends in the same moment. Signed papers stay as they are.
            $f->replaces_id === null || CountryForm::query()->whereKey($f->replaces_id)->whereNull('off_at')->update(['off_at' => now(), 'off_by' => $me->name]);
            $this->log->hq($me, 'country.form-checked', ['country' => $code, 'title' => $f->title]);
        });
    }

    public function off(string $code, string $id, HqMember $me): void
    {
        $f = CountryForm::query()->where('country', $code)->whereNull('off_at')->findOrFail($id);
        $f->update(['off_at' => now(), 'off_by' => $me->name]);
        $this->log->hq($me, 'country.form-off', ['country' => $code, 'title' => $f->title]);
    }

    /** The first practice of a country. This opens nothing: it only says where we stand beside somebody. */
    public function pilot(string $code, ?string $centre, HqMember $me): void
    {
        DB::transaction(function () use ($code, $centre, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["country-pilot-{$code}"]);

            if ($centre === null) {
                DB::table('country_pilots')->where('country', $code)->whereNull('off_at')->update(['off_at' => now()]);
            } else {
                $of = Centre::query()->where(['status' => 'active', 'country' => $code])->whereNull('practice_of')->findOrFail($centre);
                DB::table('country_pilots')->where('country', $code)->whereNull('off_at')->exists() && throw new Refusal('This country has a first practice already.');
                DB::table('country_pilots')->insert(['country' => $code, 'for_centre_id' => $of->id, 'by' => $me->name, 'created_at' => now()]);
            }

            $this->log->hq($me, 'country.pilot', ['country' => $code]);
        });
    }
}
