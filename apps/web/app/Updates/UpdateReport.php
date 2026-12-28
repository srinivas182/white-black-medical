<?php

declare(strict_types=1);

namespace App\Updates;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Shop\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Updates in the shape that screens need. */
final readonly class UpdateReport
{
    public function __construct(private UpdateRules $rules, private Updates $updates, private UpdateDesk $desk) {}

    /** What a person of HQ has to look at. */
    public function waiting(): int
    {
        return $this->updates->rows()->filter(fn (Update $u): bool => isset($this->rules->all[$u->key]) && in_array($u->state, ['paused', 'back'], true))->count();
    }

    /** @return array<string, mixed> */
    public function page(): array
    {
        $list = array_map(fn (string $key): array => $this->line($key), array_keys($this->rules->all));
        $releases = DB::table('releases')->orderByDesc('id')->limit(20)->get();
        $paces = Centre::query()->where('status', 'active')->selectRaw('news_pace, count(*) as n')->groupBy('news_pace')->pluck('n', 'news_pace');

        return [
            'updates' => $list,
            'numbers' => ['out' => count(array_filter($list, fn (array $u): bool => in_array($u['state'], ['running', 'paused'], true))), 'ready' => count(array_filter($list, fn (array $u): bool => $u['state'] === 'ready')), 'back' => DB::table('update_events')->where('text', 'like', 'took it back%')->where('created_at', '>', now()->subYear())->count(), 'volunteers' => (int) ($paces['first'] ?? 0)],
            'paces' => [['name' => 'First', 'value' => (int) ($paces['first'] ?? 0)], ['name' => 'With most others', 'value' => (int) ($paces['normal'] ?? 0)], ['name' => 'Last', 'value' => (int) ($paces['last'] ?? 0)]],
            'program' => ['cell' => config()->string('platform.cell'), 'version' => config()->string('platform.version')],
            'releases' => array_values($releases->map(fn (object $r): array => ['id' => (int) $r->id, 'cell' => $r->cell, 'version' => $r->version, 'step' => $r->step, 'ok' => (bool) $r->ok, 'at' => $this->time((string) $r->created_at), 'checks' => json_decode((string) $r->checks, true, flags: JSON_THROW_ON_ERROR)])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function file(string $key, string $find): array
    {
        abort_unless(isset($this->rules->all[$key]), 404);
        $row = $this->updates->rows()->get($key);
        $vendors = $this->rules->forVendors($key);
        $names = fn (array $ids): array => ($vendors ? Vendor::query() : Centre::query())->whereKey($ids)->pluck('name', 'id')->all();
        $voices = DB::table('update_voices')->where('update_key', $key)->orderByDesc('updated_at')->limit(30)->get();
        $errors = DB::table('update_errors')->where('update_key', $key)->when($row, fn ($q, Update $u) => $q->where('created_at', '>=', $u->started_at))->selectRaw('page, count(*) as n, count(distinct coalesce(for_centre_id, for_vendor_id)) as centres')->groupBy('page')->orderByDesc('n')->limit(8)->get();
        $who = $names($voices->pluck('for_centre_id')->all());

        return [
            'update' => $this->line($key),
            'first' => $row === null ? [] : array_values($names($row->first)),
            'chart' => $row === null ? null : $this->chart($row),
            'errors' => array_values($errors->map(fn (object $e): array => ['name' => $e->page, 'value' => (int) $e->n, 'note' => 'in '.$e->centres.' '.($vendors ? 'vendor' : 'centre').($e->centres === 1 ? '' : 's')])->all()),
            'voices' => array_values($voices->map(fn (object $v): array => ['id' => $v->id, 'centre' => $who[$v->for_centre_id] ?? '', 'good' => (bool) $v->good, 'words' => $v->words, 'at' => $this->time((string) $v->updated_at)])->all()),
            'events' => array_values(DB::table('update_events')->where('update_key', $key)->orderByDesc('id')->limit(50)->get()->map(fn (object $e): array => ['id' => (int) $e->id, 'actor' => $e->actor, 'text' => $e->text, 'at' => $this->time((string) $e->created_at)])->all()),
            // Who asked for it stands first. Searched on the server: there can be very many.
            'centres' => $vendors ? $this->vendors($find) : array_values(Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->where('news_pace', '<>', 'last')->when($find !== '', fn (Builder $q) => $q->where('name', 'ilike', '%'.addcslashes($find, '%_\\').'%'))
                ->orderByRaw("case news_pace when 'first' then 0 else 1 end")->orderBy('name')->limit(12)->get()->map(fn (Centre $c): array => ['id' => $c->id, 'name' => $c->name, 'asked' => $c->news_pace === 'first'])->all()),
            'rules' => ['least' => $this->rules->number('firstLeast'), 'most' => $this->rules->number('firstMost')],
        ];
    }

    /** @return list<array<string, mixed>> For the start page of a centre: what is new, and what was taken back */
    public function forStaff(Centre $centre, StaffMember $me): array
    {
        $mine = DB::table('update_voices')->where(['for_centre_id' => $centre->id, 'staff_member_id' => $me->id])->pluck('good', 'update_key');
        $news = [];

        foreach ($this->updates->rows() as $row) {
            $about = $this->rules->all[$row->key] ?? null;
            $gone = $row->state === 'back' && $this->rules->isFor($row->key, $centre) && $row->updated_at?->greaterThan(now()->subDays(7)) && Updates::reached($row, $centre);

            if ($about !== null && $this->rules->isFor($row->key, $centre) && ($gone || ($row->isOut() && Updates::inside($row, $centre)))) {
                $news[] = ['key' => $row->key, 'title' => $about['title'], 'words' => $gone ? $about['back'] : $about['words'], 'where' => $gone ? null : $about['where'], 'gone' => $gone, 'said' => $mine->has($row->key) ? ((bool) $mine[$row->key] ? 'good' : 'wrong') : null];
            }
        }

        return $news;
    }

    /** @return array<string, mixed> */
    private function line(string $key): array
    {
        $about = $this->rules->all[$key];
        $row = $this->updates->rows()->get($key);
        $health = $row === null ? null : $this->desk->health($row);
        $of = $this->takers($key)->count();

        return [
            'law' => null, 'who' => 'centre', ...array_diff_key($about, ['where' => 0, 'for' => 0]), 'state' => $row->state ?? 'ready', 'percent' => $row->percent ?? 0, 'why' => $row?->why, 'since_step' => $row === null ? null : $this->time((string) $row->step_at),
            'has' => $row === null || $row->state === 'back' ? 0 : $this->has($row), 'of' => $of, 'next' => $row === null ? null : $this->rules->after($row->percent), 'waves' => $this->rules->waves,
            'stops' => $row?->state === 'running' ? $this->desk->stops($row, $health) : null,
            'health' => $health === null ? null : ['verdict' => $health->verdict, 'words' => $health->words, 'with' => $health->with, 'without' => $health->without, 'wrong' => $health->wrong, 'good' => $health->good, 'enough' => $this->rules->number('enoughPages')],
        ];
    }

    /** @return Builder<Centre>|Builder<Vendor> */
    private function takers(string $key): Builder
    {
        return $this->rules->forVendors($key) ? Vendor::query()->where('stage', 'active') : Centre::query()->where('status', 'active')->when($this->rules->all[$key]['package'] ?? null, fn (Builder $q, string $package) => $q->where('package', $package));
    }

    /** @return list<array{id: string, name: string, asked: bool}> */
    private function vendors(string $find): array
    {
        return array_values(Vendor::query()->where('stage', 'active')->where('news_pace', '<>', 'last')->when($find !== '', fn (Builder $q) => $q->where('name', 'ilike', '%'.addcslashes($find, '%_\\').'%'))
            ->orderByRaw("case news_pace when 'first' then 0 else 1 end")->orderBy('name')->limit(12)->get()->map(fn (Vendor $v): array => ['id' => $v->id, 'name' => $v->name, 'asked' => $v->news_pace === 'first'])->all());
    }

    private function has(Update $row): int
    {
        $all = $this->takers($row->key);

        if ($row->percent >= 100 || $row->state === 'done') {
            return $all->count();
        }

        // The place in the line is a sum over the name, so it is counted here and not by the database.
        return $row->percent === 0 ? count($row->first) : $all->get(['id', 'news_pace'])->filter(fn (Centre|Vendor $c): bool => Updates::inside($row, $c))->count();
    }

    /** @return array{labels: list<string>, with: list<float>, without: list<float>} Errors per hundred pages and day */
    private function chart(Update $row): array
    {
        $days = DB::table('update_counts')->where('update_key', $row->key)->where('hour', '>=', now()->subDays(13)->startOfDay())->orderBy('hour')->get()
            ->groupBy(fn (object $c): string => Carbon::parse((string) $c->hour)->setTimezone(Country::zone())->format('j M'));
        $part = fn ($of, bool $with): float => ($pages = $of->where('with_it', $with)->sum('pages')) === 0 ? 0.0 : round(100 * $of->where('with_it', $with)->sum('errors') / $pages, 1);

        return ['labels' => array_values($days->keys()->all()), 'with' => array_values($days->map(fn ($of): float => $part($of, true))->all()), 'without' => array_values($days->map(fn ($of): float => $part($of, false))->all())];
    }

    private function time(string $at): string
    {
        return Carbon::parse($at)->setTimezone(Country::zone())->format('D j M, H:i');
    }
}
