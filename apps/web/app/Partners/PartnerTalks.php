<?php

declare(strict_types=1);

namespace App\Partners;

use App\Refusal;
use Illuminate\Support\Facades\DB;

/** The own list of a partner: with which practices it talks. HQ sees how many, not which. */
final readonly class PartnerTalks
{
    private const int MOST = 1000;

    public function add(Partner $p, string $name, string $town, PartnerPerson $by): void
    {
        DB::transaction(function () use ($p, $name, $town, $by): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["partner-talks:{$p->id}"]);
            PartnerTalk::query()->where('partner_id', $p->id)->count() >= self::MOST && throw new Refusal('The list is full. Take out some that said no.');
            PartnerTalk::query()->where('partner_id', $p->id)->whereRaw('lower(name) = lower(?) and lower(town) = lower(?)', [$name, $town])->exists() && throw new Refusal('This practice is on your list already.');
            PartnerTalk::create(['partner_id' => $p->id, 'name' => $name, 'town' => $town, 'by' => $by->name]);
        });
    }

    public function move(Partner $p, string $id, string $state, string $note, ?string $next, PartnerPerson $by): void
    {
        PartnerTalk::query()->where('partner_id', $p->id)->findOrFail($id)->update(['state' => $state, 'note' => $note, 'next_on' => $state === 'no' ? null : $next, 'by' => $by->name]);
    }

    public function drop(Partner $p, string $id): void
    {
        PartnerTalk::query()->where('partner_id', $p->id)->findOrFail($id)->delete();
    }
}
