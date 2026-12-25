<?php

declare(strict_types=1);

namespace App\Sharing;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Identity\Account;
use App\Identity\Person;
use App\Look\Looks;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Shares in the shape that screens need. */
final readonly class ShareReport
{
    private const string ZONE = 'Africa/Johannesburg';

    public function __construct(private ShareRules $rules, private Looks $looks, private CentreContext $context) {}

    /** @return array<string, mixed> */
    public function mine(Account $account): array
    {
        $people = $account->people()->oldest()->orderBy('id')->get();
        $links = CareLink::query()->whereIn('person_id', $people->modelKeys())->oldest()->get();
        $shares = Share::query()->with(['person', 'looks'])->where('account_id', $account->id)->latest()->orderByDesc('id')->limit(50)->get();
        $names = $this->names($links->pluck('for_centre_id')->merge($shares->pluck('for_centre_id'))->filter()->unique()->values());
        $lines = $shares->map(fn (Share $s): array => $this->line($s, $names));
        $month = now()->subDays(30);

        return [
            'people' => array_values($people->map(fn (Person $p): array => [
                'id' => $p->id, 'name' => $p->first_name, 'adult' => $p->relation !== 'self' && $p->isAdult(), 'private' => $p->keepsSecrets(),
                'centres' => array_values($links->where('person_id', $p->id)->map(fn (CareLink $l): array => ['id' => $l->for_centre_id, 'name' => $names[$l->for_centre_id] ?? ''])->unique('id')->all()),
            ])->all()),
            'asked' => array_values($lines->where('state', 'asked')->all()), 'open' => array_values($lines->whereIn('state', ['ready', 'open'])->all()), 'old' => array_values($lines->whereIn('state', ['ended', 'refused'])->take(20)->all()),
            'looks' => $shares->sum(fn (Share $s): int => $s->looks->where('created_at', '>=', $month)->count()),
        ];
    }

    /** @return list<array<string, mixed>> Everything, for the download. */
    public function all(Account $account): array
    {
        $shares = Share::query()->with(['person', 'looks'])->where('account_id', $account->id)->latest()->get();
        $names = $this->names($shares->pluck('for_centre_id')->merge($shares->pluck('hides')->flatten())->filter()->unique()->values());

        return array_values($shares->map(fn (Share $s): array => $this->line($s, $names, 1000))->all());
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function line(Share $s, array $names, int $looks = 20): array
    {
        return [
            'id' => $s->id, 'who' => $s->person->first_name, 'person' => $s->person_id, 'centre' => $names[$s->for_centre_id ?? ''] ?? null, 'state' => $s->now(), 'by' => $s->opened_by ?? $s->asked_by,
            'reason' => $s->reason === null ? null : $this->rules->reasons[$s->reason], 'shows' => array_values(array_intersect_key($this->rules->shows, array_flip($s->shows))),
            'hides' => array_values(array_filter(array_map(fn (string $id): ?string => $names[$id] ?? null, $s->hides))), 'until' => $this->at($s->state === 'ready' ? $s->code_ends_at : $s->ends_at), 'at' => $this->at($s->created_at),
            'looks' => array_values($s->looks->take($looks)->map(fn (Look $l): array => ['id' => $l->id, 'name' => $l->name, 'at' => $this->at($l->created_at)])->all()),
        ];
    }

    /**
     * @param  Collection<int, string>  $ids
     * @return array<string, string>
     */
    private function names(Collection $ids): array
    {
        // The shown name is kept inside each centre.
        return Centre::query()->whereKey($ids->all())->get()->mapWithKeys(fn (Centre $c): array => [$c->id => $this->context->run($c->id, fn (): string => $this->looks->of($c)->name())])->all();
    }

    private function at(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone(self::ZONE)->format('j M, H:i');
    }
}
