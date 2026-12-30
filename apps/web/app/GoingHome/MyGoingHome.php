<?php

declare(strict_types=1);

namespace App\GoingHome;

use App\AfterHome\MyAfterHome;
use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Wards\MyStays;
use App\Wards\Stay;

/** The page for going home, on the phone of the patient. It stays there afterwards. Only for yourself and your young children. */
final readonly class MyGoingHome
{
    public function __construct(private LinkedFiles $files, private HomeDesk $desk, private HomePages $pages, private HomeRules $rules, private Looks $looks) {}

    /** @return array{rows: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        $rows = [];

        foreach ($this->links($account) as $link) {
            array_push($rows, ...($this->files->inside($link, fn (Centre $centre): array => $this->desk->on($centre) ? array_map(fn (HomePaper $p): array => $this->row($p, $centre, $link), $this->papers($link)) : []) ?? []));
        }

        usort($rows, fn (array $a, array $b): int => [$b['signed']['at'], $b['id']] <=> [$a['signed']['at'], $a['id']]);

        return ['rows' => array_slice($rows, 0, $this->rules->number('mostPapers'))];
    }

    /** @return ?int How many have something open. Null: there is none */
    public function fresh(Account $account): ?int
    {
        $rows = $this->page($account)['rows'];

        return $rows === [] ? null : count(array_filter($rows, fn (array $r): bool => $r['read'] === null || ($r['after']['questions'] ?? null) !== null || in_array('asked', array_column($r['after']['report']['doors'] ?? [], 'state'), true)));
    }

    /**
     * @param  'said'|'read'|'ask'  $kind
     * @param  array<string, mixed>  $body
     */
    public function say(Account $account, string $linkId, string $id, string $kind, array $body, string $key): void
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless(MyStays::sees($link), 404);
        $this->files->inside($link, function (Centre $centre) use ($account, $link, $id, $kind, $body, $key): bool {
            $paper = $this->desk->on($centre) ? HomePaper::query()->whereNotNull('signed_at')->whereIn('stay_id', Stay::query()->where('patient_id', $link->patient_id)->select('id'))->find($id) : null;
            $paper ?? abort(404);
            // Only a language that this patient could really see.
            $kind !== 'read' || isset($this->pages->texts($paper)[(string) $body['lang']]) || abort(404);
            $me = $account->people()->where('relation', 'self')->first();
            $name = $me === null ? 'The account of the patient' : "{$me->first_name} {$me->last_name}";
            $this->desk->say($id, $kind, $body, $link->person->relation === 'self' ? $name : "{$name}, for {$link->person->first_name}", $key, $centre);

            return true;
        }) ?? abort(404);
    }

    /** @return list<array<string, mixed>> For "download my data" */
    public function export(Account $account): array
    {
        return array_map(fn (array $r): array => ['person' => $r['who'], 'centre' => $r['centre'], 'signed' => $r['signed'], 'page' => array_map(fn (array $l): array => ['part' => $r['texts']['en']["title.{$l['kind']}"], ...array_diff_key($l, ['key' => 0, 'kind' => 0])], $r['lines']), 'said_back' => (array) $r['said'], 'read' => $r['read'], 'questions' => array_map(fn (array $a): array => array_diff_key($a, ['id' => 0]), $r['asks']), 'after' => $r['after']], $this->page($account)['rows']);
    }

    /** @return array<string, mixed> */
    private function row(HomePaper $p, Centre $centre, CareLink $link): array
    {
        $country = Country::of($centre->country);
        $stay = HomeDesk::stay($p);
        $texts = $this->pages->texts($p);
        $all = HomeDesk::lines(...array_values(HomePaper::query()->where('stay_id', $stay->id)->pluck('id')->map(strval(...))->all()));
        $lines = $all->where('paper_id', $p->id);
        $read = $lines->where('kind', 'read')->last();

        return [
            'id' => $p->id, 'link' => $link->id, 'who' => $link->person->first_name, 'self' => $link->person->relation === 'self', 'centre' => $this->looks->of($centre)->name(), 'inside' => $stay->state === 'in', 'gone' => $stay->ended_at?->copy()->setTimezone($country->timezone)->toDateString(),
            'signed' => ['by' => (string) StaffMember::query()->find($p->signed_by)?->name, 'at' => $this->pages->time($p->signed_at ?? $p->created_at, $country)], 'lines' => $p->lines, 'texts' => $texts, 'langs' => array_map(fn (string $l): array => ['key' => $l, 'title' => $this->pages->language($l)], array_keys($texts)),
            'medicines' => $this->pages->list($stay, $centre, $country), 'emergency' => $country->emergency, 'read' => $read === null ? null : $this->pages->language((string) $read->body['lang']), 'said' => (object) $this->pages->said($lines, $country), 'mayAsk' => HomeDesk::mayAsk($p, $stay, $centre), 'asksUntil' => $p->asks_until, 'asks' => $this->pages->asks($all, $country), 'after' => app(MyAfterHome::class)->part($stay, $centre),
        ];
    }

    /** @return list<HomePaper> */
    private function papers(CareLink $link): array
    {
        $stays = Stay::query()->where('patient_id', $link->patient_id)->get()->filter(HomeDesk::goes(...))->modelKeys();

        return array_values(HomePaper::query()->whereIn('stay_id', $stays)->whereNotNull('signed_at')->whereNull('off_at')->orderByDesc('signed_at')->orderBy('id')->limit($this->rules->number('mostPapers'))->get()->all());
    }

    /** @return list<CareLink> */
    private function links(Account $account): array
    {
        return array_values(CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...))->all());
    }
}
