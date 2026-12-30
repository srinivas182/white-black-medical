<?php

declare(strict_types=1);

namespace App\FamilySays;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Wards\MyStays;
use Illuminate\Support\Carbon;

/** On the phone of a patient or a parent: tell a centre how it was, and read the answer. */
final readonly class MySays
{
    public function __construct(private LinkedFiles $files, private SayDesk $desk, private SayRules $rules, private Looks $looks) {}

    /** @return array{places: list<array{link: string, centre: string, who: string, self: bool}>, rows: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        [$places, $rows] = [[], []];

        foreach ($this->links($account) as $link) {
            $this->files->inside($link, function (Centre $centre) use ($link, &$places, &$rows): void {
                $name = $this->looks->of($centre)->name();
                $this->desk->on($centre) && $places[] = ['link' => $link->id, 'centre' => $name, 'who' => $link->person->first_name, 'self' => $link->person->relation === 'self'];
                array_push($rows, ...$this->rows($link, $name, $centre));
            });
        }

        usort($rows, fn (array $a, array $b): int => [$b['at'], $b['id']] <=> [$a['at'], $a['id']]);

        return ['places' => $places, 'rows' => $rows];
    }

    /** @return ?int Answers of the last days. Null: no centre of this person asks */
    public function news(Account $account): ?int
    {
        $any = false;
        $n = 0;

        foreach ($this->links($account) as $link) {
            $this->files->inside($link, function (Centre $centre) use ($link, &$any, &$n): void {
                $any = $any || $this->desk->on($centre);
                $n += FamilySayLine::query()->where('kind', 'answer')->where('created_at', '>', now()->subDays($this->rules->number('freshDays')))->whereIn('say_id', FamilySay::query()->where('link_id', $link->id)->select('id'))->count();
            });
        }

        return $any || $n > 0 ? $n : null;
    }

    /** @param  array{link: string, about: string, hard: int, words: string, named: bool, key: string}  $said */
    public function tell(Account $account, array $said): void
    {
        $link = CareLink::mine($account, $said['link']);
        abort_unless(MyStays::sees($link), 404);
        $this->files->inside($link, function (Centre $centre) use ($link, $said): bool {
            abort_unless($this->desk->on($centre), 404);
            $name = "{$link->person->first_name} {$link->person->last_name}";
            $who = $link->person->relation === 'self' ? $name : "A parent of {$name}";
            $this->desk->tell(['about' => $said['about'], 'hard' => $said['hard'], 'words' => $said['words'], 'name' => $said['named'] ? $who : null, 'key' => $said['key']], $link->id);

            return true;
        }) ?? abort(404);
    }

    /** @return list<array<string, mixed>> For "download my data" */
    public function export(Account $account): array
    {
        return array_map(fn (array $r): array => array_diff_key($r, ['id' => 0]), $this->page($account)['rows']);
    }

    /** @return list<array<string, mixed>> */
    private function rows(CareLink $link, string $centre, Centre $of): array
    {
        $zone = Country::of($of->country)->timezone;
        $time = fn (Carbon $at): string => $at->copy()->setTimezone($zone)->format('Y-m-d H:i');

        return array_values(FamilySay::query()->with('lines')->where('link_id', $link->id)->orderByDesc('created_at')->limit(50)->get()->map(fn (FamilySay $s): array => ['id' => $s->id, 'centre' => $centre, 'about' => $s->about, 'hard' => $s->hard, 'words' => $s->words, 'named' => $s->name !== null, 'at' => $time($s->created_at), 'state' => $s->state() === 'new' ? 'new' : ($s->answer() === null ? 'look' : 'done'), 'answer' => ($a = $s->answer()) === null ? null : ['words' => (string) $a->words, 'at' => $time($a->created_at)]])->all());
    }

    /** @return list<CareLink> */
    private function links(Account $account): array
    {
        return array_values(CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(MyStays::sees(...))->all());
    }
}
